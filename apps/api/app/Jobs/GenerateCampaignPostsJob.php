<?php

namespace App\Jobs;

use App\Domain\AI\AiGenerationService;
use App\Domain\Content\MonthlyUsageGuard;
use App\Domain\Content\PostService;
use App\Models\Campaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Validation\ValidationException;

/**
 * Generates a campaign's drafts, one AI text generation per post
 * (Module 11 Phase 1). Never runs in the HTTP request — the generate
 * endpoint only flips the campaign to `generating` and dispatches this.
 *
 * - Reloads the campaign and returns silently when it is missing or
 *   no longer `generating` (a second dispatch / a deleted campaign
 *   never generates twice).
 * - Before EACH generation it re-checks AI text credits: on
 *   exhaustion it stops, records the message in last_error and moves
 *   the campaign to `awaiting_approval` with whatever was generated
 *   (even zero drafts — the error is visible and the user can retry
 *   after the limit resets or the plan changes).
 * - Each prompt carries a variation marker ("(post variation i of n)")
 *   so no two drafts share a prompt — and the text is never reused
 *   from a previous generation.
 * - PostService::createPost may also throw ValidationException (its
 *   scheduled-posts check): same treatment as credit exhaustion.
 * - A provider failure (AiProviderException) is NOT swallowed: the
 *   exception bubbles so the queue retries the job (tries 3, backoff
 *   60/300/900s) and the campaign stays `generating`. The loop resumes
 *   from the first missing variation (already-generated drafts are
 *   counted), so a retry never duplicates a draft.
 */
final class GenerateCampaignPostsJob implements ShouldQueue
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

        if ($campaign === null || $campaign->status !== Campaign::STATUS_GENERATING) {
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
        $total = $campaign->total_posts;

        // Resume point: a retried job picks up after the drafts it
        // already produced instead of generating them a second time.
        $start = $campaign->posts()->count() + 1;

        for ($i = $start; $i <= $total; $i++) {
            try {
                $guard->checkAiTextCredits($workspace);
            } catch (ValidationException $e) {
                $campaign->update([
                    'status' => Campaign::STATUS_AWAITING_APPROVAL,
                    'last_error' => self::firstMessage($e),
                ]);

                return;
            }

            // AiProviderException and the "not configured" validation
            // error deliberately escape this loop: the job fails and
            // the queue retries it; the campaign stays `generating`.
            // A credit-exhaustion validation error from the atomic
            // reservation inside generateText() is different: the
            // pre-check above can no longer see the limit (counting
            // moved into the reservation), so exhaustion surfaces here
            // instead — stop with what was generated, as above.
            try {
                $result = $ai->generateText(
                    $workspace,
                    $creator,
                    $campaign->subject." (post variation {$i} of {$total})",
                    'friendly',
                    'medium',
                );
            } catch (ValidationException $e) {
                if (!self::isCreditError($e)) {
                    throw $e;
                }

                $campaign->update([
                    'status' => Campaign::STATUS_AWAITING_APPROVAL,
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
                // Scheduled-posts limit hit mid-loop: same treatment as
                // credit exhaustion — keep what was generated.
                $campaign->update([
                    'status' => Campaign::STATUS_AWAITING_APPROVAL,
                    'last_error' => self::firstMessage($e),
                ]);

                return;
            }

            $post->update([
                'campaign_id' => $campaign->getKey(),
                'ai_generation_id' => $result['generation']->getKey(),
            ]);
        }

        $campaign->update(['status' => Campaign::STATUS_AWAITING_APPROVAL]);
    }

    private static function firstMessage(ValidationException $e): string
    {
        $messages = $e->errors();

        foreach ($messages as $fieldMessages) {
            foreach ((array) $fieldMessages as $message) {
                return (string) $message;
            }
        }

        return 'Generation stopped: the plan limit was reached.';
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
