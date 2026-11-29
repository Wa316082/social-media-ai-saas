<?php
namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\UpdatePlanEntitlementData;
use App\Enums\PlanStatus;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlanEntitlementService
{
    /**
     * Atomically update one or more entitlements
     * belonging to a draft subscription plan.
     *
     * @param array<int, array<string, mixed>> $changes
     */
    public function updateDraft(
        Plan $plan,
        array $changes
    ): Collection {
        if ($changes === []) {
            throw ValidationException::withMessages([
                'entitlements' => [
                    'At least one entitlement is required.',
                ],
            ]);
        }

        // Validate all changes before starting the transaction.
        $updates = [];

        foreach ($changes as $change) {
            if (!is_array($change)) {
                throw ValidationException::withMessages([
                    'entitlements' => [
                        'Each entitlement must be an object.',
                    ],
                ]);
            }

            $data = UpdatePlanEntitlementData::fromArray(
                $change
            );

            $key = $data->feature->value;

            if (isset($updates[$key])) {
                throw ValidationException::withMessages([
                    'entitlements' => [
                        "Duplicate feature: {$key}.",
                    ],
                ]);
            }

            $updates[$key] = $data;
        }

        return DB::transaction(function () use (
            $plan,
            $updates
        ): Collection {
            // Lock the parent to coordinate concurrent edits.
            $lockedPlan = Plan::query()
                ->lockForUpdate()
                ->findOrFail($plan->getKey());

            if ($lockedPlan->status !== PlanStatus::Draft) {
                throw ValidationException::withMessages([
                    'plan' => [
                        'Only draft plans can have their entitlements changed.',
                    ],
                ]);
            }

            foreach ($updates as $data) {
                $lockedPlan->entitlements()->updateOrCreate(
                    [
                        'feature_key' => $data->feature->value,
                    ],
                    [
                        'is_enabled' => $data->enabled,
                        'limit_value' => $data->limitValue,
                    ]
                );
            }

            return $lockedPlan->entitlements()
                ->orderBy('feature_key')
                ->get();

        }, attempts: 3);
    }
}
