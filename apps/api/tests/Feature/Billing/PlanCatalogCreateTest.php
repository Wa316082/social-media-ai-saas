<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Enums\PlanFeature;
use App\Enums\PlanStatus;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlanCatalogCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_draft_plan_with_disabled_features(): void
    {
        $data = CreatePlanData::fromArray([
            'code' => 'professional',
            'name' => 'Professional',
            'description' => 'For growing businesses',
            'trial_days' => 14,
        ]);

        $plan = app(PlanCatalogService::class)
            ->createDraft($data);

        $this->assertNotEmpty($plan->public_id);

        $this->assertSame(
            PlanStatus::Draft,
            $plan->status
        );

        $this->assertFalse($plan->is_public);

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'code' => 'professional',
            'trial_days' => 14,
            'status' => 'draft',
        ]);

        $this->assertCount(
            count(PlanFeature::cases()),
            $plan->entitlements
        );

        $this->assertTrue(
            $plan->entitlements->every(
                fn ($entitlement) =>
                    $entitlement->is_enabled === false
            )
        );
    }

    public function test_duplicate_plan_code_is_rejected(): void
    {
        $service = app(PlanCatalogService::class);

        $service->createDraft(
            CreatePlanData::fromArray([
                'code' => 'starter',
                'name' => 'Starter',
            ])
        );

        $this->expectException(
            ValidationException::class
        );

        CreatePlanData::fromArray([
            'code' => 'starter',
            'name' => 'Another Starter',
        ]);
    }

    public function test_unsafe_creation_fields_are_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        CreatePlanData::fromArray([
            'code' => 'agency',
            'name' => 'Agency',
            'status' => 'active',
            'is_public' => true,
        ]);
    }

    public function test_invalid_plan_code_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        CreatePlanData::fromArray([
            'code' => 'Invalid Plan Code!',
            'name' => 'Invalid Plan',
        ]);
    }
}
