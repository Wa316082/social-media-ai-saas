<?php
namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Enums\BillingInterval;
use App\Enums\PlanPriceStatus;
use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\PlanPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PlanPriceCatalogService
{
    /**
     * Create a price without making it available for sale.
     */
    public function createDraft(
        Plan $plan,
        CreatePlanPriceData $data
    ): PlanPrice {
        return DB::transaction(function () use ($plan, $data): PlanPrice {
            $lockedPlan = $this->lockEditablePlan($plan);
            return $this->insertDraft($lockedPlan, $data);
        }, attempts: 3);
    }

    /**
     * Activate an existing draft price.
     *
     * Any previous active price for the same
     * plan, currency and interval is archived.
     */
    public function activate(
        Plan $plan,
        PlanPrice $price
    ): PlanPrice {
        return DB::transaction(function () use ($plan, $price): PlanPrice {
            $lockedPlan = $this->lockEditablePlan($plan);
            $current = $lockedPlan->prices()
                ->whereKey($price->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->status === PlanPriceStatus::Archived) {
                throw ValidationException::withMessages([
                    'price' => [
                        'Archived prices cannot be reactivated. Create a new version.',
                    ],
                ]);
            }

            // Repeated activation of the current price is safe.
            if ($current->status === PlanPriceStatus::Active) {
                return $current;
            }

            $this->archiveCurrent(
                $lockedPlan,
                $current->currency,
                $current->billing_interval
            );

            $current->status = PlanPriceStatus::Active;
            $current->save();

            return $current->refresh();
        }, attempts: 3);
    }

    /**
     * Atomically replace the current active price
     * with a new version.
     */
    public function replaceActive(
        Plan $plan,
        CreatePlanPriceData $data
    ): PlanPrice {
        return DB::transaction(function () use ($plan, $data): PlanPrice {
            $lockedPlan = $this->lockEditablePlan($plan);
            $newPrice = $this->insertDraft($lockedPlan, $data);
            $this->archiveCurrent(
                $lockedPlan,
                $data->currency,
                $data->billingInterval
            );

            $newPrice->status = PlanPriceStatus::Active;
            $newPrice->save();
            return $newPrice->refresh();
        }, attempts: 3);
    }

    /**
     * Lock the parent plan to serialize price
     * operations for the same subscription plan.
     */
    private function lockEditablePlan(Plan $plan): Plan
    {
        $locked = Plan::query()
            ->lockForUpdate()
            ->findOrFail($plan->getKey());

        if ($locked->status === PlanStatus::Archived) {
            throw ValidationException::withMessages([
                'plan' => [
                    'Archived plans cannot receive new prices.',
                ],
            ]);
        }

        return $locked;
    }

    /**
     * Create a server-generated immutable version ID.
     */
    private function insertDraft(
        Plan $plan,
        CreatePlanPriceData $data
    ): PlanPrice {
        $code = implode('_', [
            $plan->code,
            strtolower($data->currency),
            $data->billingInterval->value,
            strtolower((string) Str::ulid()),
        ]);

        return $plan->prices()->create([
            'code' => $code,
            'currency' => $data->currency,
            'billing_interval' => $data->billingInterval->value,
            'amount_minor' => $data->amountMinor,
            'status' => PlanPriceStatus::Draft->value,
        ]);
    }

    /**
     * Retire previous active versions without
     * deleting or changing their price amounts.
     */
    private function archiveCurrent(
        Plan $plan,
        string $currency,
        BillingInterval $interval
    ): void {
        $activePrices = $plan->prices()
            ->where('currency', $currency)
            ->where('billing_interval', $interval->value)
            ->where('status', PlanPriceStatus::Active->value)
            ->lockForUpdate()
            ->get();

        foreach ($activePrices as $price) {
            $price->status = PlanPriceStatus::Archived;
            $price->save();
        }
    }
}
