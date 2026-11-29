<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Filament\Resources\Plans\Pages\ViewPlan;
use App\Filament\Resources\Plans\PlanResource;
use App\Models\Plan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlanLifecycleAdminTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(
        PlatformRole $role = PlatformRole::SuperAdmin
    ): void {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $user->platformStaff()->create([
            'role' => $role->value,
            'status' => PlatformStaffStatus::Active->value,
        ]);

        Filament::setCurrentPanel(
            Filament::getPanel('admin')
        );

        $this->actingAs($user);
    }

    private function makePlan(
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

    private function configurePlan(Plan $plan): void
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

    public function test_draft_shows_publish_and_archive(): void
    {
        $this->signIn();
        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertOk()
            ->assertActionVisible('publishPlan')
            ->assertActionVisible('archivePlan')
            ->assertActionHidden('hidePlan');
    }

    public function test_incomplete_plan_cannot_be_published(): void
    {
        $this->signIn();
        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('publishPlan');

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'status' => 'draft',
            'is_public' => 0,
        ]);
    }

    public function test_plan_without_features_cannot_be_published(): void
    {
        $this->signIn();
        $plan = $this->makePlan();

        app(PlanPriceCatalogService::class)
            ->replaceActive(
                $plan,
                CreatePlanPriceData::fromArray([
                    'currency' => 'USD',
                    'billing_interval' => 'monthly',
                    'amount_minor' => 4900,
                ])
            );

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('publishPlan');

        $this->assertSame(
            'draft',
            $plan->fresh()->status->value
        );

        $this->assertFalse(
            $plan->fresh()->is_public
        );
    }

    public function test_complete_plan_can_be_published(): void
    {
        $this->signIn();

        $plan = $this->makePlan();
        $this->configurePlan($plan);

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('publishPlan');

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'status' => 'active',
            'is_public' => 1,
        ]);
    }

    public function test_active_plan_can_be_hidden_and_republished(): void
    {
        $this->signIn();

        $plan = $this->makePlan();
        $this->configurePlan($plan);

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('publishPlan');

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertActionVisible('hidePlan')
            ->callAction('hidePlan');

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'status' => 'active',
            'is_public' => 0,
        ]);

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertActionVisible('publishPlan')
            ->callAction('publishPlan');

        $this->assertTrue($plan->fresh()->is_public);
    }

    public function test_archiving_preserves_catalog_history(): void
    {
        $this->signIn();

        $plan = $this->makePlan();
        $this->configurePlan($plan);

        $priceCount = $plan->prices()->count();
        $featureCount = $plan->entitlements()->count();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('archivePlan');

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'status' => 'archived',
            'is_public' => 0,
        ]);

        $this->assertSame(
            $priceCount,
            $plan->prices()->count()
        );

        $this->assertSame(
            $featureCount,
            $plan->entitlements()->count()
        );

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertActionHidden('publishPlan')
            ->assertActionHidden('hidePlan')
            ->assertActionHidden('archivePlan');
    }

    public function test_archived_draft_cannot_be_republished(): void
    {
        $this->signIn();

        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('archivePlan');

        $this->assertSame(
            'archived',
            $plan->fresh()->status->value
        );

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertActionHidden('publishPlan');
    }

    public function test_support_staff_cannot_access_plan_management(): void
    {
        $this->signIn(PlatformRole::Support);

        $plan = $this->makePlan();

        $this->get(
            PlanResource::getUrl('view', [
                'record' => $plan,
            ])
        )->assertForbidden();
    }
}
