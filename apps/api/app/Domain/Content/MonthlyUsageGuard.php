<?php

namespace App\Domain\Content;

use App\Domain\Billing\Services\WorkspaceEntitlementService;
use App\Enums\PlanFeature;
use App\Models\AiGeneration;
use App\Models\Post;
use App\Models\Workspace;
use Illuminate\Validation\ValidationException;

/**
 * Monthly entitlement enforcement for content + AI (Module 10).
 *
 * This counts rows created in the current calendar month — a REAL
 * count, not a guess — against the workspace's plan allowance
 * (null limit = unlimited). It is NOT the atomic usage ledger from
 * docs 4.7.6: concurrent requests could still race past the limit by
 * one, and that ledger remains future work. Do not claim atomic
 * enforcement for these checks.
 */
final class MonthlyUsageGuard
{
    public function __construct(
        private WorkspaceEntitlementService $entitlements,
    ) {}

    /** 422 when the workspace has no current access or is over its scheduled-posts limit. */
    public function checkScheduledPosts(Workspace $workspace): void
    {
        $allowance = $this->entitlements->allowance($workspace, PlanFeature::ScheduledPosts);

        if (!$allowance->enabled) {
            throw ValidationException::withMessages([
                'workspace' => ['An active subscription or trial is required'],
            ]);
        }

        if ($allowance->limit === null) {
            return;
        }

        $used = $this->countThisMonth(
            Post::query()->where('workspace_id', $workspace->getKey())
        );

        if ($used >= $allowance->limit) {
            throw ValidationException::withMessages([
                'scheduled_posts' => ["Your plan allows {$allowance->limit} scheduled post(s) per month and {$used} have already been created this month."],
            ]);
        }
    }

    /** 422 when the workspace has no current access or is over its AI text credit limit. */
    public function checkAiTextCredits(Workspace $workspace): void
    {
        $allowance = $this->entitlements->allowance($workspace, PlanFeature::AITextCredits);

        if (!$allowance->enabled) {
            throw ValidationException::withMessages([
                'workspace' => ['An active subscription or trial is required'],
            ]);
        }

        if ($allowance->limit === null) {
            return;
        }

        $used = $this->countThisMonth(
            AiGeneration::query()->where('workspace_id', $workspace->getKey())
        );

        if ($used >= $allowance->limit) {
            throw ValidationException::withMessages([
                'ai_text_credits' => ["Your plan allows {$allowance->limit} AI text generation(s) per month and {$used} have already been used this month."],
            ]);
        }
    }

    private function countThisMonth($query): int
    {
        // Real row count for this calendar month (UTC, matching the
        // stored created_at). See the class docblock for the race caveat.
        return $query
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();
    }
}
