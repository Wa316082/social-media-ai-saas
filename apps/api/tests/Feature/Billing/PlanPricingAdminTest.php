<?php

namespace Tests\Feature\Billing;


use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Enums\PlanStatus;
use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Filament\Resources\Plans\Pages\ViewPlan;
use App\Models\Plan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlanPricingAdminTest extends TestCase
{
    use RefreshDatabase;

    private function signInAsSuperAdmin(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $user->platformStaff()->create([
            'role' => PlatformRole::SuperAdmin->value,
            'status' => PlatformStaffStatus::Active->value,
        ]);

        Filament::setCurrentPanel(
            Filament::getPanel('admin')
        );

        $this->actingAs($user);
    }

    private function makePlan(): Plan
    {
        return app(PlanCatalogService::class)
            ->createDraft(
                CreatePlanData::fromArray([
                    'code' => 'professional',
                    'name' => 'Professional',
                ])
            );
    }

    public function test_admin_can_add_active_price(): void
    {
        $this->signInAsSuperAdmin();

        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertOk()
            ->callAction('addPrice', data: [
                'currency' => 'USD',
                'billing_interval' => 'monthly',
                'amount' => '49.00',
                'availability' => 'active',
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('plan_prices', [
            'plan_id' => $plan->id,
            'currency' => 'USD',
            'billing_interval' => 'monthly',
            'amount_minor' => 4900,
            'status' => 'active',
        ]);
    }

    public function test_price_replacement_keeps_history(): void
    {
        $this->signInAsSuperAdmin();

        $plan = $this->makePlan();

        $page = Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ]);

        $page->callAction('addPrice', data: [
            'currency' => 'USD',
            'billing_interval' => 'monthly',
            'amount' => '49.00',
            'availability' => 'active',
        ])->assertHasNoFormErrors();

        $page->callAction('addPrice', data: [
            'currency' => 'USD',
            'billing_interval' => 'monthly',
            'amount' => '59.00',
            'availability' => 'active',
        ])->assertHasNoFormErrors();

        $this->assertDatabaseHas('plan_prices', [
            'plan_id' => $plan->id,
            'amount_minor' => 4900,
            'status' => 'archived',
        ]);

        $this->assertDatabaseHas('plan_prices', [
            'plan_id' => $plan->id,
            'amount_minor' => 5900,
            'status' => 'active',
        ]);
    }

    public function test_archived_plan_has_no_add_price_action(): void
    {
        $this->signInAsSuperAdmin();

        $plan = $this->makePlan();

        $plan->update([
            'status' => PlanStatus::Archived->value,
        ]);

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertOk()
            ->assertActionHidden('addPrice');
    }

    public function test_invalid_decimal_amount_is_rejected(): void
    {
        $this->signInAsSuperAdmin();

        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('addPrice', data: [
                'currency' => 'USD',
                'billing_interval' => 'monthly',
                'amount' => '19.999',
                'availability' => 'active',
            ])
            ->assertHasFormErrors(['amount']);

        $this->assertSame(
            0,
            $plan->prices()->count()
        );
    }
}

