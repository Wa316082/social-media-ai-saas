<?php
namespace App\Domain\Billing\Services;

use App\Enums\PlanFeature;
use App\Enums\PlanPriceStatus;
use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlanLifecycleService
{
    /**
     * Publish a draft or hidden active plan.
     */
    public function publish(Plan $plan): Plan
    {
        return DB::transaction(function () use ($plan): Plan {
            $locked = $this->lockPlan($plan);

            if ($locked->status === PlanStatus::Archived) {
                throw ValidationException::withMessages([
                    'plan' => [
                        'Archived plans cannot be republished.',
                    ],
                ]);
            }

            $this->assertPublishable($locked);

            $locked->status = PlanStatus::Active;
            $locked->is_public = true;
            $locked->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    /**
     * Remove an active plan from public availability.
     *
     * Does not cancel existing subscriptions.
     */
    public function hide(Plan $plan): Plan
    {
        return DB::transaction(function () use ($plan): Plan {
            $locked = $this->lockPlan($plan);

            if ($locked->status !== PlanStatus::Active) {
                throw ValidationException::withMessages([
                    'plan' => [
                        'Only active plans can be hidden.',
                    ],
                ]);
            }

            $locked->is_public = false;
            $locked->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    /**
     * Permanently retire a plan from new sales.
     *
     * Existing prices and entitlements are preserved.
     */
    public function archive(Plan $plan): Plan
    {
        return DB::transaction(function () use ($plan): Plan {
            $locked = $this->lockPlan($plan);

            if ($locked->status === PlanStatus::Archived) {
                return $locked;
            }

            $locked->status = PlanStatus::Archived;
            $locked->is_public = false;
            $locked->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    private function lockPlan(Plan $plan): Plan
    {
        return Plan::query()
            ->lockForUpdate()
            ->findOrFail($plan->getKey());
    }

    /**
     * Validate every required condition before publication.
     */
    private function assertPublishable(Plan $plan): void
    {
        $prices = $plan->prices()
            ->where(
                'status',
                PlanPriceStatus::Active->value
            )
            ->get();

        if ($prices->isEmpty()) {
            throw ValidationException::withMessages([
                'prices' => [
                    'Activate at least one price before publishing.',
                ],
            ]);
        }

        // Check that no two active prices compete
        // for the same currency and billing interval.
        $seen = [];

        foreach ($prices as $price) {
            $key = $price->currency . ':' .
                $price->billing_interval->value;

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'prices' => [
                        "Multiple active prices exist for {$key}.",
                    ],
                ]);
            }

            $seen[$key] = true;
        }

        // Core functionality required for a social SaaS.
        // AI credits remain optional for different plan tiers.
        $requiredFeatures = [
            PlanFeature::SocialAccounts,
            PlanFeature::ScheduledPosts,
        ];

        $entitlements = $plan->entitlements()
            ->whereIn(
                'feature_key',
                array_map(
                    fn (PlanFeature $feature) => $feature->value,
                    $requiredFeatures
                )
            )
            ->get()
            ->keyBy(
                fn (PlanEntitlement $entitlement) =>
                $entitlement->feature_key->value
            );

        foreach ($requiredFeatures as $feature) {
            $entitlement = $entitlements->get($feature->value);

            if (
                $entitlement === null ||
                !$entitlement->is_enabled
            ) {
                throw ValidationException::withMessages([
                    'entitlements' => [
                        "Enable {$feature->value} before publishing.",
                    ],
                ]);
            }

            // NULL means an intentionally unlimited allowance.
            if (
                $entitlement->limit_value !== null &&
                $entitlement->limit_value < 1
            ) {
                throw ValidationException::withMessages([
                    'entitlements' => [
                        "Invalid allowance for {$feature->value}.",
                    ],
                ]);
            }
        }
    }
}
