<?php

namespace App\Domain\Content;

use App\Domain\Billing\Services\WorkspaceEntitlementService;
use App\Enums\PlanFeature;
use App\Models\Post;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Product quota check. Must be called under a locked Workspace row
 * when a post is first scheduled (see PostService/SchedulingQuotaService).
 *
 * AI text is reserved by UsageReservationService, not by row counts.
 */
final class MonthlyUsageGuard
{
    public function __construct(private WorkspaceEntitlementService $entitlements) {}

    public function requireContentAccess(Workspace $workspace): void
    {
        if (!$this->entitlements->allowance($workspace, PlanFeature::ScheduledPosts)->enabled) {
            throw ValidationException::withMessages([
                'workspace' => ['An active subscription or trial is required.'],
            ]);
        }
    }

    public function checkScheduledPosts(
        Workspace $workspace,
        CarbonInterface $scheduledAt,
        ?int $excludePostId = null,
    ): void {
        $allowance = $this->entitlements->allowance($workspace, PlanFeature::ScheduledPosts);
        if (!$allowance->enabled) {
            throw ValidationException::withMessages([
                'workspace' => ['An active subscription or trial is required.'],
            ]);
        }
        if ($allowance->limit === null) return;

        // Count by scheduled publishing month in UTC (not creation month).
        // Drafts/cancelled posts have no scheduled_at and consume no quota.
        $monthStart = $scheduledAt->copy()->utc()->startOfMonth();
        $monthEnd = $monthStart->copy()->addMonth();

        $query = Post::query()
            ->where('workspace_id', $workspace->id)
            ->where('scheduled_at', '>=', $monthStart)
            ->where('scheduled_at', '<', $monthEnd);

        if ($excludePostId !== null) {
            $query->where('id', '!=', $excludePostId);
        }

        if ($query->count() >= $allowance->limit) {
            throw ValidationException::withMessages([
                'scheduled_posts' => ['Your scheduled-post allowance is used for that month.'],
            ]);
        }
    }

    /** Legacy call retained for existing callers; actual AI reservation is atomic. */
    public function checkAiTextCredits(Workspace $workspace): void
    {
        if (!$this->entitlements->allowance($workspace, PlanFeature::AITextCredits)->enabled) {
            throw ValidationException::withMessages([
                'ai_text_credits' => ['AI text credits are not available on your subscription.'],
            ]);
        }
    }
}
