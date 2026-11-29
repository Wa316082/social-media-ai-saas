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

class PlanFeaturesAdminTest extends TestCase
{
    use RefreshDatabase;

    private function signInAsAdmin(): void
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

    public function test_admin_can_configure_plan_features(): void
    {
        $this->signInAsAdmin();
        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->assertOk()
            ->callAction('manageFeatures', data: [
                'social_accounts_max_enabled' => true,
                'social_accounts_max_limit' => 5,
                'scheduled_posts_monthly_enabled' => true,
                'scheduled_posts_monthly_limit' => 300,
                'ai_text_credits_monthly_enabled' => true,
                'ai_text_credits_monthly_limit' => 1000,
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'social_accounts.max',
            'is_enabled' => 1,
            'limit_value' => 5,
        ]);

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'scheduled_posts.monthly',
            'is_enabled' => 1,
            'limit_value' => 300,
        ]);
    }

    public function test_admin_can_set_unlimited_ai_credits(): void
    {
        $this->signInAsAdmin();
        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('manageFeatures', data: [
                'ai_text_credits_monthly_enabled' => true,
                'ai_text_credits_monthly_limit' => null,
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'ai_text_credits.monthly',
            'is_enabled' => 1,
            'limit_value' => null,
        ]);
    }

    public function test_admin_can_enable_approval_workflow(): void
    {
        $this->signInAsAdmin();
        $plan = $this->makePlan();

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])
            ->callAction('manageFeatures', data: [
                'approval_workflow_enabled' => true,
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => 'approval_workflow.enabled',
            'is_enabled' => 1,
            'limit_value' => null,
        ]);
    }

    public function test_active_plan_hides_feature_editor(): void
    {
        $this->signInAsAdmin();
        $plan = $this->makePlan();

        $plan->update([
            'status' => PlanStatus::Active->value,
        ]);

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])->assertOk()->assertActionHidden('manageFeatures');
    }

    public function test_archived_plan_hides_feature_editor(): void
    {
        $this->signInAsAdmin();
        $plan = $this->makePlan();

        $plan->update([
            'status' => PlanStatus::Archived->value,
        ]);

        Livewire::test(ViewPlan::class, [
            'record' => $plan->getRouteKey(),
        ])->assertOk()->assertActionHidden('manageFeatures');
    }
}
