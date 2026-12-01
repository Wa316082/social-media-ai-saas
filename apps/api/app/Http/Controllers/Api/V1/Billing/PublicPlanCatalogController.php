<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Enums\PlanPriceStatus;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanPrice;
use Illuminate\Http\JsonResponse;

/**
 * Customer plan catalog. Authenticated, but the same list for every
 * customer — only active, public plans with only their active prices.
 * Never exposes gateway session keys or checkout internals.
 */
final class PublicPlanCatalogController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $plans = Plan::query()->publiclyAvailable()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with([
                'prices' => fn ($query) => $query
                    ->where('status', PlanPriceStatus::Active->value)
                    ->orderBy('id'),
                'entitlements' => fn ($query) => $query->orderBy('id'),
            ])
            ->get();

        return response()->json([
            'plans' => $plans->map(fn (Plan $plan): array => [
                'id' => $plan->public_id,
                'code' => $plan->code,
                'name' => $plan->name,
                'description' => $plan->description,
                'trial_days' => $plan->trial_days,
                'sort_order' => $plan->sort_order,
                'prices' => $plan->prices->map(fn (PlanPrice $price): array => [
                    'id' => $price->getKey(),
                    'code' => $price->code,
                    'currency' => $price->currency,
                    'billing_interval' => $price->billing_interval->value,
                    'amount_minor' => $price->amount_minor,
                    'purchasable' => $this->isPurchasable($price),
                ])->values()->all(),
                'entitlements' => $plan->entitlements->map(fn ($row): array => [
                    'feature_key' => $row->feature_key->value,
                    'is_enabled' => $row->is_enabled,
                    'limit_value' => $row->limit_value,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    /**
     * Same BDT range SSLCOMMERZ checkout enforces
     * (SslCommerzCheckoutService): BDT only, between the configured
     * min/max amount in minor units (BDT 10.00 – 500,000.00 by default).
     */
    private function isPurchasable(PlanPrice $price): bool
    {
        return $price->currency === 'BDT'
            && $price->amount_minor >= (int) config('sslcommerz_billing.min_amount_minor', 1000)
            && $price->amount_minor <= (int) config('sslcommerz_billing.max_amount_minor', 50000000);
    }
}
