<?php
namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\CreatePlanData;
use App\Enums\PlanFeature;
use App\Enums\PlanStatus;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;

final class PlanCatalogService
{
    public function createDraft(
        CreatePlanData $data
    ): Plan {
        return DB::transaction(function () use ($data): Plan {
            $plan = Plan::query()->create([
                'code' => $data->code,
                'name' => $data->name,
                'description' => $data->description,
                'trial_days' => $data->trialDays,
                'sort_order' => $data->sortOrder,
                'status' => PlanStatus::Draft->value,
                'is_public' => false,
            ]);

            foreach (PlanFeature::cases() as $feature) {
                $plan->entitlements()->create([
                    'feature_key' => $feature->value,
                    'is_enabled' => false,
                    'limit_value' => null,
                ]);
            }
            return $plan->load('entitlements');

        }, attempts: 3);
    }
}
