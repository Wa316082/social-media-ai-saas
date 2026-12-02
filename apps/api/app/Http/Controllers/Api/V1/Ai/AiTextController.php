<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Domain\AI\AiGenerationService;
use App\Domain\AI\Exceptions\AiProviderException;
use App\Domain\Content\MonthlyUsageGuard;
use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AI text generation (Module 10, docs 6.1; Gemini driver Module 10.1).
 * Owner-only.
 *
 * Response (under data): {text, generation_id, provider:
 * "stub"|"gemini"|"openai", is_test, model}. When no driver is
 * configured the service throws a validation error → 422 "AI text
 * generation is not configured" (never a 500). A provider failure is
 * recorded as a failed generation and answers 502 — except a Gemini
 * free-tier 429, which answers 429 (see AiProviderException::$status).
 */
final class AiTextController extends Controller
{
    use CustomerBilling;

    public function __construct(
        private AiGenerationService $ai,
        private MonthlyUsageGuard $usage,
    ) {}

    public function generate(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:2000'],
            'tone' => ['nullable', 'string', 'in:friendly,professional,playful'],
            'length' => ['nullable', 'string', 'in:short,medium'],
        ]);

        // Monthly AI credit check (real row count — see MonthlyUsageGuard).
        $this->usage->checkAiTextCredits($workspace);

        try {
            $result = $this->ai->generateText(
                $workspace,
                $request->user(),
                $data['prompt'],
                $data['tone'] ?? 'friendly',
                $data['length'] ?? 'medium',
            );
        } catch (AiProviderException $e) {
            return ApiResponse::error($e->getMessage(), $e->status);
        }

        return ApiResponse::success([
            'text' => $result['text'],
            'generation_id' => $result['generation']->getKey(),
            'provider' => $result['provider'],
            'is_test' => $result['is_test'],
            'model' => $result['model'],
        ], 'Text generated.', 201);
    }
}
