<?php

namespace App\Domain\Content;

use App\Domain\Billing\Services\WorkspaceEntitlementService;
use App\Enums\PlanFeature;
use App\Models\AiGeneration;
use App\Models\Workspace;
use App\Models\WorkspaceUsageReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atomic monthly AI credit reservations.
 * All reservations for a workspace serialize through the workspace row lock.
 */
final class UsageReservationService
{
    public function __construct(private WorkspaceEntitlementService $entitlements) {}

    public function reserveAiText(Workspace $workspace): WorkspaceUsageReservation
    {
        return DB::transaction(function () use ($workspace): WorkspaceUsageReservation {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $allowance = $this->entitlements->allowance($locked, PlanFeature::AITextCredits);

            if (!$allowance->enabled) {
                // The allowance cannot distinguish "no current access"
                // from "a live subscription without the AI feature", and
                // the caller-facing message must. A published plan always
                // enables scheduled_posts, so that allowance is a reliable
                // "has current access" probe.
                $hasAccess = $this->entitlements->allowance($locked, PlanFeature::ScheduledPosts)->enabled;

                throw ValidationException::withMessages(
                    $hasAccess
                        ? ['ai_text_credits' => ['Your current subscription does not include AI text credits.']]
                        : ['workspace' => ['An active subscription or trial is required.']]
                );
            }

            $start = now('UTC')->startOfMonth();
            $end = $start->copy()->addMonth();

            if ($allowance->limit !== null) {
                $reserved = (int) WorkspaceUsageReservation::query()
                    ->where('workspace_id', $locked->id)
                    ->where('feature_key', PlanFeature::AITextCredits->value)
                    ->where('period', $start->format('Y-m'))
                    ->whereIn('status', ['reserved', 'consumed'])
                    ->sum('units');

                // Count successes created before this ledger was deployed,
                // and any unlinked successes (repair/migration cases).
                $legacySuccesses = AiGeneration::query()
                    ->where('workspace_id', $locked->id)
                    ->where('status', AiGeneration::STATUS_COMPLETED)
                    ->where('created_at', '>=', $start)
                    ->where('created_at', '<', $end)
                    ->whereNotIn('id', function ($q) {
                        $q->select('ai_generation_id')
                            ->from('workspace_usage_reservations')
                            ->whereNotNull('ai_generation_id')
                            ->where('status', 'consumed');
                    })
                    ->count();

                if ($reserved + $legacySuccesses >= $allowance->limit) {
                    throw ValidationException::withMessages([
                        'ai_text_credits' => ['Your monthly AI text generation allowance has been reached.'],
                    ]);
                }
            }

            return WorkspaceUsageReservation::query()->create([
                'workspace_id' => $locked->id,
                'feature_key' => PlanFeature::AITextCredits->value,
                'period' => $start->format('Y-m'),
                'units' => 1,
                'status' => 'reserved',
            ]);
        }, attempts: 3);
    }

    public function consume(WorkspaceUsageReservation $reservation, int $generationId): void
    {
        DB::transaction(function () use ($reservation, $generationId): void {
            $current = WorkspaceUsageReservation::query()
                ->lockForUpdate()->findOrFail($reservation->id);
            if ($current->status !== 'reserved') return;
            $current->update(['status' => 'consumed', 'ai_generation_id' => $generationId]);
        }, attempts: 3);
    }

    public function release(WorkspaceUsageReservation $reservation): void
    {
        DB::transaction(function () use ($reservation): void {
            $current = WorkspaceUsageReservation::query()
                ->lockForUpdate()->findOrFail($reservation->id);
            if ($current->status === 'reserved') {
                $current->update(['status' => 'released']);
            }
        }, attempts: 3);
    }
}
