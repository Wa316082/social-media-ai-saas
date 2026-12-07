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

/**
 * One auto slot of a running campaign (Phase 2): generates ONE fresh
 * post and publishes it automatically — no manual approval step.
 *
 * The due command (`campaigns:publish-due`) has ALREADY claimed this
 * slot by advancing the campaign's next_run_at inside a transaction,
 * so a second dispatch of the same slot cannot exist; this job only
 * ever produces one post per run.
 *
 * - Returns silently when the campaign is missing or no longer
 *   `active` (stopped / completed / deleted between dispatch and
 *   run — nothing is generated).
 * - Completion is checked FIRST: if the published count already
 *   reached total_posts, the campaign is completed here and nothing
 *   is generated (belt and braces next to the post-publish check
 *   below).
 * - Before generating it re-checks AI text credits; on exhaustion
 *   the campaign STOPS with last_error set (same stop-with-error
 *   semantics as the Phase 1 batch job) and nothing is generated.
 * - Each prompt carries a sequence marker ("auto post N") plus a
 *   random suffix, so no two auto posts share a prompt — and the text
 *   is never reused from a previous generation.
 * - The post is created through PostService (its scheduled-posts
 *   check applies) and marked approved_at by the job itself: auto
 *   posts are approved by the campaign, not by hand. It is then
 *   published by running PublishPostJob synchronously, so this job
 *   knows the outcome and can complete the campaign in the same run.
 * - A provider failure (AiProviderException) is NOT swallowed: the
 *   exception bubbles so the queue retries the job (tries 3, backoff
 *   60/300/900s) and the campaign stays `active` — the slot was
 *   already claimed, so a retry generates one post, never a second
 *   one for the same slot. A failed slot is simply skipped; the next
 *   due tick carries on.
 */
final class GenerateAndPublishCampaignPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** Backoff between attempts: 60s, 5m, 15m. */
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

        // Already at the limit (e.g. a manual publish finished it)?
        // Complete here instead of generating one post too many.
        if ($this->isComplete($campaign)) {
            $campaign->update([
                'status' => Campaign::STATUS_COMPLETED,
                'next_run_at' => null,
            ]);

            return;
        }

        /** @var MonthlyUsageGuard $guard */
        $guard = app(MonthlyUsageGuard::class);
        /** @var AiGenerationService $ai */
        $ai = app(AiGenerationService::class);
        /** @var PostService $posts */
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

        // AiProviderException deliberately escapes: the job fails and
        // the queue retries it; the campaign stays `active`. A
        // credit-exhaustion validation error from the atomic
        // reservation inside generateText() is different: the pre-check
        // above can no longer see the limit (counting moved into the
        // reservation), so exhaustion surfaces here instead — stop
        // with last_error, as above. The "not configured" validation
        // error (field prompt) is not a credit error and keeps bubbling.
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

        // Auto posts are approved by the campaign itself, so they never
        // sit in the manual-approval queue and publish-now works on
        // them too. Queued (not draft) so PublishPostJob can claim it.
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

    /**
     * True when the validation error is a credit/subscription error
     * from the atomic reservation (field ai_text_credits, or workspace
     * when the workspace has no current access). Anything else — e.g.
     * "AI text generation is not configured" (field prompt) — is not
     * a credit error and must keep bubbling so the queue retries.
     */
    private static function isCreditError(ValidationException $e): bool
    {
        $fields = array_keys($e->errors());

        return in_array('ai_text_credits', $fields, true)
            || in_array('workspace', $fields, true);
    }
}
