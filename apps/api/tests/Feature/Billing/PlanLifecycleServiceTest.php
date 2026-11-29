<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Enums\PlanPriceStatus;
use App\Enums\PlanStatus;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlanLifecycleServiceTest extends TestCase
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

    private function createActivePrice(Plan $plan): void
    {
        app(PlanPriceCatalogService::class)
            ->replaceActive(
                $plan,
                CreatePlanPriceData::fromArray([
                    'currency' => 'USD',
                    'billing_interval' => 'monthly',
                    'amount_minor' => 4900,
                ])
            );
    }

    private function configureRequiredFeatures(
        Plan $plan
    ): void {
        app(PlanEntitlementService::class)
            ->updateDraft($plan, [
                [
                    'feature_key' => 'social_accounts.max',
                    'is_enabled' => true,
                    'limit_value' => 5,
                ],
                [
                    'feature_key' => 'scheduled_posts.monthly',
                    'is_enabled' => true,
                    'limit_value' => 300,
                ],
            ]);
    }

    private function configurePublishablePlan(
        Plan $plan
    ): void {
        $this->createActivePrice($plan);
        $this->configureRequiredFeatures($plan);
    }

    public function test_cannot_publish_without_active_price(): void
    {
        $plan = $this->createPlan();

        $this->expectException(ValidationException::class);

        app(PlanLifecycleService::class)->publish($plan);
    }

    public function test_cannot_publish_without_required_features(): void
    {
        $plan = $this->createPlan();
        $this->createActivePrice($plan);

        try {
            app(PlanLifecycleService::class)->publish($plan);
            $this->fail('Expected validation failure.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                PlanStatus::Draft,
                $plan->fresh()->status
            );

            $this->assertFalse(
                $plan->fresh()->is_public
            );
        }
    }

    public function test_cannot_publish_with_only_one_core_feature(): void
    {
        $plan = $this->createPlan();
        $this->createActivePrice($plan);

        app(PlanEntitlementService::class)
            ->updateDraft($plan, [
                [
                    'feature_key' => 'social_accounts.max',
                    'is_enabled' => true,
                    'limit_value' => 5,
                ],
            ]);

        $this->expectException(ValidationException::class);

        app(PlanLifecycleService::class)->publish($plan);
    }

    public function test_valid_plan_can_be_published(): void
    {
        $plan = $this->createPlan();
        $this->configurePublishablePlan($plan);

        $published = app(PlanLifecycleService::class)
            ->publish($plan);

        $this->assertSame(
            PlanStatus::Active,
            $published->status
        );

        $this->assertTrue($published->is_public);

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'status' => 'active',
            'is_public' => 1,
        ]);

        $this->assertTrue(
            Plan::query()
                ->publiclyAvailable()
                ->whereKey($plan->id)
                ->exists()
        );
    }

    public function test_active_plan_can_be_hidden_and_republished(): void
    {
        $plan = $this->createPlan();
        $this->configurePublishablePlan($plan);

        $service = app(PlanLifecycleService::class);

        $service->publish($plan);

        $hidden = $service->hide($plan);

        $this->assertSame(
            PlanStatus::Active,
            $hidden->status
        );

        $this->assertFalse($hidden->is_public);

        $this->assertFalse(
            Plan::query()
                ->publiclyAvailable()
                ->whereKey($plan->id)
                ->exists()
        );

        $republished = $service->publish($plan);

        $this->assertTrue($republished->is_public);
    }

    public function test_archiving_preserves_price_and_entitlements(): void
    {
        $plan = $this->createPlan();
        $this->configurePublishablePlan($plan);

        $service = app(PlanLifecycleService::class);

        $service->publish($plan);

        $priceCount = $plan->prices()->count();

        $entitlementCount = $plan
            ->entitlements()
            ->count();

        $archived = $service->archive($plan);

        $this->assertSame(
            PlanStatus::Archived,
            $archived->status
        );

        $this->assertFalse($archived->is_public);

        $this->assertSame(
            $priceCount,
            $plan->prices()->count()
        );

        $this->assertSame(
            $entitlementCount,
            $plan->entitlements()->count()
        );

        $this->assertSame(
            1,
            $plan->prices()
                ->where(
                    'status',
                    PlanPriceStatus::Active->value
                )
                ->count()
        );

        $this->assertFalse(
            Plan::query()
                ->publiclyAvailable()
                ->whereKey($plan->id)
                ->exists()
        );
    }

    public function test_archived_plan_cannot_be_republished(): void
    {
        $plan = $this->createPlan();
        $this->configurePublishablePlan($plan);

        $service = app(PlanLifecycleService::class);

        $service->archive($plan);

        $this->expectException(ValidationException::class);

        $service->publish($plan);
    }

    public function test_publication_and_archiving_are_idempotent(): void
    {
        $plan = $this->createPlan();
        $this->configurePublishablePlan($plan);

        $service = app(PlanLifecycleService::class);

        $first = $service->publish($plan);
        $second = $service->publish($plan);

        $this->assertSame($first->id, $second->id);

        $firstArchive = $service->archive($plan);
        $secondArchive = $service->archive($plan);

        $this->assertSame(
            PlanStatus::Archived,
            $firstArchive->status
        );

        $this->assertSame(
            PlanStatus::Archived,
            $secondArchive->status
        );
    }

    public function test_duplicate_active_prices_block_publication(): void
    {
        $plan = $this->createPlan();
        $this->configurePublishablePlan($plan);

        // Simulate legacy or manually corrupted catalog data.
        // The normal price service prevents this situation.
        $plan->prices()->create([
            'code' => 'duplicate_price_' . $plan->id,
            'currency' => 'USD',
            'billing_interval' => 'monthly',
            'amount_minor' => 5900,
            'status' => PlanPriceStatus::Active->value,
        ]);

        $this->expectException(ValidationException::class);

        app(PlanLifecycleService::class)->publish($plan);
    }

    public function test_draft_plan_cannot_be_hidden(): void
    {
        $plan = $this->createPlan();

        $this->expectException(ValidationException::class);

        app(PlanLifecycleService::class)->hide($plan);
    }
}
