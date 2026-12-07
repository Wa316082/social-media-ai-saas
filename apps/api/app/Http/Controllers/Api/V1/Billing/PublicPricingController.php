<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Enums\PlanPriceStatus;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class PublicPricingController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $plans = Plan::query()
            ->publiclyAvailable()
            ->with([
                'prices' => fn ($q) => $q->where('status', PlanPriceStatus::Active->value),
                'entitlements',
            ])
            ->orderBy('sort_order')
            ->get()
            ->map(function (Plan $plan): array {
                return [
                    'id' => $plan->public_id,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'trial_days' => $plan->trial_days,
                    'prices' => $plan->prices->map(fn ($p) => [
                        'id' => $p->id,
                        'currency' => $p->currency,
                        'billing_interval' => $p->billing_interval->value,
                        'amount_minor' => $p->amount_minor,
                        'gateway_eligible' => $p->currency === 'BDT'
                            && $p->amount_minor >= 1000
                            && $p->amount_minor <= 50000000,
                    ])->values()->all(),
                    'entitlements' => $plan->entitlements->mapWithKeys(
                        fn ($e) => [
                            $e->feature_key->value => [
                                'enabled' => (bool) $e->is_enabled,
                                'limit' => $e->limit_value,
                            ],
                        ]
                    )->all(),
                ];
            })->values()->all();

        return ApiResponse::success(['plans' => $plans]);
    }
}
