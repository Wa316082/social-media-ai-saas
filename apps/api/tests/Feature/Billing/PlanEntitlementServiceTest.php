<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\UpdatePlanEntitlementData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Enums\PlanStatus;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlanEntitlementServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createPlan(
        string $code = 'professional'
    ): Plan {
        return app(PlanCatalogService::class)
            ->createDraft(
                CreatePlanData::fromArray([
                    'code' => $code,
                    'name' => ucfirst($code),
                ])
            );
    }

    private function update(
        Plan $plan,
        array $changes
    ): void {
        app(PlanEntitlementService::class)
            ->updateDraft($plan, $changes);
    }

    private function entitlement(
        string $feature,
        bool $enabled,
        ?int $limit
    ): array {
        return [
            'feature_key' => $feature,
            'is_enabled' => $enabled,
            'limit_value' => $limit,
        ];
    }

    public function test_can_set_numeric_feature_limit(): void
    {
        $plan = $this->createPlan();

        $this->update($plan, [
            $this->entitlement(
                'social_accounts.max',
                true,
                5
            ),
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'social_accounts.max',
            'is_enabled' => 1,
            'limit_value' => 5,
        ]);
    }

    public function test_can_configure_unlimited_feature(): void
    {
        $plan = $this->createPlan();

        $this->update($plan, [
            $this->entitlement(
                'ai_text_credits.monthly',
                true,
                null
            ),
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'ai_text_credits.monthly',
            'is_enabled' => 1,
            'limit_value' => null,
        ]);
    }

    public function test_can_enable_boolean_feature(): void
    {
        $plan = $this->createPlan();

        $this->update($plan, [
            $this->entitlement(
                'approval_workflow.enabled',
                true,
                null
            ),
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'approval_workflow.enabled',
            'is_enabled' => 1,
        ]);
    }

    public function test_multiple_features_update_together(): void
    {
        $plan = $this->createPlan();

        $this->update($plan, [
            $this->entitlement(
                'social_accounts.max',
                true,
                5
            ),
            $this->entitlement(
                'brands.max',
                true,
                3
            ),
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'social_accounts.max',
            'limit_value' => 5,
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'brands.max',
            'limit_value' => 3,
        ]);
    }

    public function test_rejects_unknown_feature(): void
    {
        $plan = $this->createPlan();

        $this->expectException(
            ValidationException::class
        );

        $this->update($plan, [
            $this->entitlement(
                'unlimited_everything',
                true,
                100
            ),
        ]);
    }

    public function test_boolean_feature_rejects_numeric_limit(): void
    {
        $this->expectException(
            ValidationException::class
        );

        UpdatePlanEntitlementData::fromArray(
            $this->entitlement(
                'approval_workflow.enabled',
                true,
                10
            )
        );
    }

    public function test_disabled_feature_rejects_limit(): void
    {
        $this->expectException(
            ValidationException::class
        );

        UpdatePlanEntitlementData::fromArray(
            $this->entitlement(
                'social_accounts.max',
                false,
                5
            )
        );
    }

    public function test_zero_limit_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        UpdatePlanEntitlementData::fromArray(
            $this->entitlement(
                'social_accounts.max',
                true,
                0
            )
        );
    }

    public function test_active_plan_cannot_be_modified(): void
    {
        $plan = $this->createPlan();

        $plan->update([
            'status' => PlanStatus::Active->value,
        ]);

        $this->expectException(
            ValidationException::class
        );

        $this->update($plan, [
            $this->entitlement(
                'social_accounts.max',
                true,
                5
            ),
        ]);
    }

    public function test_archived_plan_cannot_be_modified(): void
    {
        $plan = $this->createPlan();

        $plan->update([
            'status' => PlanStatus::Archived->value,
        ]);

        $this->expectException(
            ValidationException::class
        );

        $this->update($plan, [
            $this->entitlement(
                'social_accounts.max',
                true,
                5
            ),
        ]);
    }

    public function test_duplicate_features_do_not_save(): void
    {
        $plan = $this->createPlan();

        try {
            $this->update($plan, [
                $this->entitlement(
                    'social_accounts.max',
                    true,
                    5
                ),
                $this->entitlement(
                    'social_accounts.max',
                    true,
                    10
                ),
            ]);

            $this->fail('Expected validation failure.');
        } catch (ValidationException $exception) {
            $this->assertDatabaseHas('plan_entitlements', [
                'plan_id' => $plan->id,
                'feature_key' => 'social_accounts.max',
                'is_enabled' => 0,
                'limit_value' => null,
            ]);
        }
    }

    public function test_entitlements_are_isolated_by_plan(): void
    {
        $starter = $this->createPlan('starter');
        $agency = $this->createPlan('agency');

        $this->update($starter, [
            $this->entitlement(
                'social_accounts.max',
                true,
                5
            ),
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $starter->id,
            'feature_key' => 'social_accounts.max',
            'is_enabled' => 1,
            'limit_value' => 5,
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $agency->id,
            'feature_key' => 'social_accounts.max',
            'is_enabled' => 0,
            'limit_value' => null,
        ]);
    }
}
