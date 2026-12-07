<?php

namespace App\Jobs;

use App\Domain\AI\AiGenerationService;
use App\Domain\AI\Exceptions\AiProviderException;
use App\Domain\Content\MonthlyUsageGuard;
use App\Domain\Content\PostService;
use App\Models\Campaign;
use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GenerateAndPublishCampaignPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly int $campaignId,
    ) {}

    public function handle(): void
    {
        $campaign = Campaign::query()->find($this->campaignId);

        if ($campaign === null || $campaign->status !== Campaign::STATUS_ACTIVE) {
            return;
        }
      
        if ($this->isComplete($campaign)) {
            $campaign->update([
                'status' => Campaign::STATUS_COMPLETED,
                'next_run_at' => null,
            ]);

            return;
        }

        $guard = app(MonthlyUsageGuard::class);
        $ai = app(AiGenerationService::class);
        $posts = app(PostService::class);

        $workspace = $campaign->workspace;
        $creator = $campaign->creator;

        try {
            $guard->checkAiTextCredits($workspace);
        } catch (ValidationException $e) {
            $campaign->update([
                'status' => Campaign::STATUS_STOPPED,
                'next_run_at' => null,
                'last_error' => self::firstMessage($e),
            ]);

            return;
        }

        $sequence = $campaign->posts()->count() + 1;
        $limit = $campaign->total_posts !== null ? " of {$campaign->total_posts}" : '';
        try {
            $result = $ai->generateText(
                $workspace,
                $creator,
                $campaign->subject." (auto post {$sequence}{$limit} — ".Str::random(6).')',
                'friendly',
                'medium',
            );
        } catch (ValidationException $e) {
            if (!self::isCreditError($e)) {
                throw $e;
            }

            $campaign->update([
                'status' => Campaign::STATUS_STOPPED,
                'next_run_at' => null,
                'last_error' => self::firstMessage($e),
            ]);

            return;
        }

        try {
            $post = $posts->createPost(
                $workspace,
                $creator,
                $result['text'],
                [],
                array_values((array) $campaign->social_account_ids),
                null,
            );
        } catch (ValidationException $e) {
            // Scheduled-posts limit (or a disconnected account) hit
            // mid-run: same treatment as credit exhaustion.
            $campaign->update([
                'status' => Campaign::STATUS_STOPPED,
                'next_run_at' => null,
                'last_error' => self::firstMessage($e),
            ]);

            return;
        }
        $post->update([
            'campaign_id' => $campaign->getKey(),
            'ai_generation_id' => $result['generation']->getKey(),
            'approved_at' => now(),
            'status' => Post::STATUS_QUEUED,
        ]);

        // Publish synchronously: this job owns the slot, so it owns
        // the outcome — and can complete the campaign in this run.
        (new PublishPostJob($post->getKey()))->handle();

        // Completion: only PUBLISHED posts count toward the limit.
        $campaign->refresh();

        if ($this->isComplete($campaign)) {
            $campaign->update([
                'status' => Campaign::STATUS_COMPLETED,
                'next_run_at' => null,
            ]);
        }
    }

    private function isComplete(Campaign $campaign): bool
    {
        return $campaign->total_posts !== null
            && $campaign->publishedPosts()->count() >= $campaign->total_posts;
    }

    private static function firstMessage(ValidationException $e): string
    {
        $messages = $e->errors();

        foreach ($messages as $fieldMessages) {
            foreach ((array) $fieldMessages as $message) {
                return (string) $message;
            }
        }

        return 'Auto-publishing stopped: the plan limit was reached.';
    }
    private static function isCreditError(ValidationException $e): bool
    {
        $fields = array_keys($e->errors());

        return in_array('ai_text_credits', $fields, true)
            || in_array('workspace', $fields, true);
    }
}
