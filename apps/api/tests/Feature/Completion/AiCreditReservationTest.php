<?php

namespace Tests\Feature\Completion;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Domain\Billing\Services\WorkspaceSubscriptionService;
use App\Domain\Content\UsageReservationService;
use App\Domain\Tenancy\Services\WorkspaceProvisioningService;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AiCreditReservationTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(): Workspace
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $workspace = app(WorkspaceProvisioningService::class)->create($user, 'AI Trial');

        $plan = app(PlanCatalogService::class)->createDraft(
            CreatePlanData::fromArray(['code' => 'ai_trial', 'name' => 'AI Trial', 'trial_days' => 7])
        );

        $price = app(PlanPriceCatalogService::class)->replaceActive(
            $plan,
            CreatePlanPriceData::fromArray([
                'currency' => 'BDT', 'billing_interval' => 'monthly',
                'amount_minor' => 2000,
            ])
        );

        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 1],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 3],
            ['feature_key' => 'ai_text_credits.monthly', 'is_enabled' => true, 'limit_value' => 1],
        ]);
        app(PlanLifecycleService::class)->publish($plan);
        app(WorkspaceSubscriptionService::class)->startTrial($workspace, $plan, $price);
        return $workspace;
    }

    public function test_reservation_blocks_second_generation(): void
    {
        $workspace = $this->workspace();
        $service = app(UsageReservationService::class);
        $service->reserveAiText($workspace);

        $this->expectException(ValidationException::class);
        $service->reserveAiText($workspace);
    }

    public function test_failed_generation_releases_reserved_credit(): void
    {
        $workspace = $this->workspace();
        $service = app(UsageReservationService::class);

        $reservation = $service->reserveAiText($workspace);
        $service->release($reservation);

        $this->assertSame('reserved', $reservation->status);
        $this->assertSame('released', $reservation->fresh()->status);

        $newReservation = $service->reserveAiText($workspace);
        $this->assertSame('reserved', $newReservation->status);
    }
}
