<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Enums\PlanPriceStatus;
use App\Models\Plan;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class PlanPriceCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function createPlan(
        string $code = 'professional'
    ): Plan {
        return app(PlanCatalogService::class)->createDraft(
            CreatePlanData::fromArray([
                'code' => $code,
                'name' => ucfirst($code),
            ])
        );
    }

    private function priceData(
        int $amount = 4900,
        string $currency = 'USD',
        string $interval = 'monthly'
    ): CreatePlanPriceData {
        return CreatePlanPriceData::fromArray([
            'currency' => $currency,
            'billing_interval' => $interval,
            'amount_minor' => $amount,
        ]);
    }

    public function test_creates_draft_price(): void
    {
        $plan = $this->createPlan();

        $price = app(PlanPriceCatalogService::class)
            ->createDraft(
                $plan,
                $this->priceData()
            );

        $this->assertSame(
            PlanPriceStatus::Draft,
            $price->status
        );

        $this->assertSame(4900, $price->amount_minor);
        $this->assertSame('USD', $price->currency);
        $this->assertSame($plan->id, $price->plan_id);
        $this->assertLessThanOrEqual(120, strlen($price->code));

        $this->assertDatabaseHas('plan_prices', [
            'id' => $price->id,
            'plan_id' => $plan->id,
            'status' => 'draft',
        ]);
    }

    public function test_free_price_is_supported(): void
    {
        $plan = $this->createPlan();

        $price = app(PlanPriceCatalogService::class)
            ->createDraft(
                $plan,
                $this->priceData(0)
            );

        $this->assertSame(0, $price->amount_minor);
    }

    public function test_replacement_preserves_old_version(): void
    {
        $plan = $this->createPlan();
        $service = app(PlanPriceCatalogService::class);

        $first = $service->replaceActive(
            $plan,
            $this->priceData(4900)
        );

        $second = $service->replaceActive(
            $plan,
            $this->priceData(5900)
        );

        $this->assertSame(
            PlanPriceStatus::Archived,
            $first->fresh()->status
        );

        $this->assertSame(
            PlanPriceStatus::Active,
            $second->status
        );

        $this->assertNotSame(
            $first->code,
            $second->code
        );

        $this->assertSame(
            4900,
            $first->fresh()->amount_minor
        );

        $this->assertSame(
            5900,
            $second->amount_minor
        );

        $this->assertSame(
            2,
            $plan->prices()->count()
        );

        $this->assertSame(
            1,
            $plan->prices()
                ->where('status', 'active')
                ->count()
        );
    }

    public function test_different_intervals_remain_independent(): void
    {
        $plan = $this->createPlan();
        $service = app(PlanPriceCatalogService::class);

        $monthly = $service->replaceActive(
            $plan,
            $this->priceData(4900)
        );

        $yearly = $service->replaceActive(
            $plan,
            $this->priceData(49000, 'USD', 'yearly')
        );

        $this->assertSame(
            PlanPriceStatus::Active,
            $monthly->fresh()->status
        );

        $this->assertSame(
            PlanPriceStatus::Active,
            $yearly->fresh()->status
        );
    }

    public function test_activation_is_idempotent(): void
    {
        $plan = $this->createPlan();
        $service = app(PlanPriceCatalogService::class);

        $draft = $service->createDraft(
            $plan,
            $this->priceData()
        );

        $first = $service->activate($plan, $draft);
        $second = $service->activate($plan, $draft);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, $plan->prices()->count());
    }

    public function test_archived_price_cannot_be_reactivated(): void
    {
        $plan = $this->createPlan();
        $service = app(PlanPriceCatalogService::class);

        $old = $service->replaceActive(
            $plan,
            $this->priceData(4900)
        );

        $service->replaceActive(
            $plan,
            $this->priceData(5900)
        );

        $this->expectException(
            ValidationException::class
        );

        $service->activate($plan, $old);
    }

    public function test_published_amount_cannot_be_modified(): void
    {
        $plan = $this->createPlan();

        $price = app(PlanPriceCatalogService::class)
            ->replaceActive(
                $plan,
                $this->priceData(4900)
            );

        $this->expectException(LogicException::class);

        $price->update([
            'amount_minor' => 5900,
        ]);
    }

    public function test_price_cannot_be_activated_under_another_plan(): void
    {
        $firstPlan = $this->createPlan('starter');
        $secondPlan = $this->createPlan('agency');

        $service = app(PlanPriceCatalogService::class);

        $price = $service->createDraft(
            $firstPlan,
            $this->priceData()
        );

        $this->expectException(
            ModelNotFoundException::class
        );

        $service->activate($secondPlan, $price);
    }

    public function test_invalid_price_payload_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        CreatePlanPriceData::fromArray([
            'currency' => 'USD',
            'billing_interval' => 'monthly',
            'amount_minor' => 1999,
            'status' => 'active',
        ]);
    }

    public function test_decimal_amount_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        CreatePlanPriceData::fromArray([
            'currency' => 'USD',
            'billing_interval' => 'monthly',
            'amount_minor' => '19.99',
        ]);
    }

    public function test_archived_plan_cannot_receive_prices(): void
    {
        $plan = $this->createPlan();

        $plan->update([
            'status' => 'archived',
        ]);

        $this->expectException(
            ValidationException::class
        );

        app(PlanPriceCatalogService::class)
            ->createDraft(
                $plan,
                $this->priceData()
            );
    }
}
