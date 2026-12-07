<?php

namespace App\Domain\AI;

use App\Domain\AI\Drivers\GeminiTextGenerator;
use App\Domain\AI\Drivers\OpenAiTextGenerator;
use App\Domain\AI\Drivers\StubTextGenerator;
use App\Domain\AI\Exceptions\AiProviderException;
use App\Models\AiGeneration;
use App\Domain\Content\UsageReservationService;
use App\Models\BusinessProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Support\AiStub;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Resolves the text driver and records every generation.
 *
 * Resolution order: dev-only stub when AiStub::enabled(), else Gemini
 * when GEMINI_API_KEY is set, else OpenAI when OPENAI_API_KEY is set.
 * When none applies the endpoint answers 422 "AI text generation is
 * not configured" — checked at request time, never a 500. Every
 * generation (completed AND failed) is recorded in ai_generations so
 * the monthly credit count is real.
 */
final class AiGenerationService
{
    /**
     * @return array{generation: AiGeneration, text: string, provider: string, is_test: bool, model: string|null}
     *
     * @throws ValidationException when no driver is configured.
     * @throws AiProviderException when the provider call fails (the
     * failed generation is recorded first, then the exception rethrown).
     */
    public function generateText(Workspace $workspace, User $user, string $prompt, string $tone, string $length): array
    {
        $isTest = false;

        if (AiStub::enabled()) {
            $driver = new StubTextGenerator();
            $isTest = true;
        } else {
            $driver = GeminiTextGenerator::fromConfig()
                ?? OpenAiTextGenerator::fromConfig();

            if ($driver === null) {
                throw ValidationException::withMessages([
                    'prompt' => ['AI text generation is not configured'],
                ]);
            }
        }

        // Reserve BEFORE calling the external AI provider. Concurrent requests
        // cannot both spend the last available credit.
        $reservation = app(UsageReservationService::class)->reserveAiText($workspace);

        try {
            // Business profile (Module 11 slice 1): when the workspace
            // has one, its brand facts are prepended to the prompt the
            // DRIVER sees, so the user only ever types the subject.
            // The ai_generations row below still stores the user's
            // ORIGINAL prompt — the enriched prompt is never persisted.
            $result = $driver->generate($this->withBusinessContext($workspace, $prompt), $tone, $length);
        } catch (Throwable $e) {
            app(UsageReservationService::class)->release($reservation);
            AiGeneration::create([
                'workspace_id' => $workspace->getKey(),
                'user_id' => $user->getKey(),
                'provider' => $driver->key(),
                'model' => match ($driver->key()) {
                    'gemini' => (string) (config('ai.gemini.model') ?? 'gemini-3.8-flash'),
                    'openai' => (string) (config('ai.openai.model') ?? 'gpt-4o-mini'),
                    default => null,
                },
                'prompt' => $prompt,
                'result_text' => null,
                'status' => AiGeneration::STATUS_FAILED,
                'tokens' => null,
                'is_test' => $isTest,
            ]);

            throw $e instanceof AiProviderException
                ? $e
                : AiProviderException::short('The AI provider could not complete this request.');
        }

        $generation = AiGeneration::create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'provider' => $driver->key(),
            'model' => $result['model'] ?? null,
            'prompt' => $prompt,
            'result_text' => $result['text'],
            'status' => AiGeneration::STATUS_COMPLETED,
            'tokens' => $result['tokens'] ?? null,
            'is_test' => $isTest,
        ]);

        app(UsageReservationService::class)->consume($reservation, $generation->id);

        return [
            'generation' => $generation,
            'text' => $result['text'],
            'provider' => $driver->key(),
            'is_test' => $isTest,
            'model' => $result['model'] ?? null,
        ];
    }

    /**
     * Prepend the workspace's business profile to the prompt, as one
     * compact context block. Only fields the user actually filled in
     * are included; with no profile (or an all-empty one) the prompt
     * is returned untouched, so generation works exactly as before.
     */
    private function withBusinessContext(Workspace $workspace, string $prompt): string
    {
        $profile = BusinessProfile::query()
            ->where('workspace_id', $workspace->getKey())
            ->first();

        if ($profile === null) {
            return $prompt;
        }

        $parts = [];
        foreach ([
            'Name' => $profile->business_name,
            'About' => $profile->description,
            'Tone' => $profile->tone,
            'Audience' => $profile->target_audience,
        ] as $label => $value) {
            if (is_string($value) && trim($value) !== '') {
                // Values may already end in a period — strip it so the
                // ". " join below never produces "pastries..".
                $parts[] = "{$label}: ".rtrim(trim($value), '.');
            }
        }

        if ($parts === []) {
            return $prompt;
        }

        return 'Business context — '.implode('. ', $parts).".\n\n".$prompt;
    }
}
