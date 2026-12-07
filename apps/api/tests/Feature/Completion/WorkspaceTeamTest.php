<?php

namespace Tests\Feature\Completion;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Domain\Billing\Services\WorkspaceSubscriptionService;
use App\Domain\Tenancy\Services\WorkspaceProvisioningService;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceTeamTest extends TestCase
{
    use RefreshDatabase;

    private function setupWorkspace(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $workspace = app(WorkspaceProvisioningService::class)
            ->create($owner, 'Team Workspace');

        $plan = app(PlanCatalogService::class)->createDraft(
            CreatePlanData::fromArray([
                'code' => 'team_plan',
                'name' => 'Team Plan',
                'trial_days' => 14,
            ])
        );

        $price = app(PlanPriceCatalogService::class)->replaceActive(
            $plan,
            CreatePlanPriceData::fromArray([
                'currency' => 'BDT',
                'billing_interval' => 'monthly',
                'amount_minor' => 1900,
            ])
        );

        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 3],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 50],
            ['feature_key' => 'team_members.max', 'is_enabled' => true, 'limit_value' => 2],
        ]);
        app(PlanLifecycleService::class)->publish($plan);
        app(WorkspaceSubscriptionService::class)->startTrial($workspace, $plan, $price);
        return [$owner, $member, $workspace];
    }

    public function test_owner_invites_and_existing_user_accepts(): void
    {
        [$owner, $invitee, $workspace] = $this->setupWorkspace();

        $this->actingAs($owner)->postJson(
            "/api/v1/workspaces/{$workspace->public_id}/team/invitations",
            ['email' => $invitee->email, 'role' => 'editor']
        )->assertCreated();

        $this->actingAs($invitee)->getJson('/api/v1/team/invitations')
            ->assertOk()
            ->assertJsonFragment(['workspace_id' => $workspace->public_id]);

        $this->actingAs($invitee)->postJson(
            "/api/v1/workspaces/{$workspace->public_id}/team/accept",
            []
        )->assertOk();

        $this->assertDatabaseHas('workspace_members', [
            'workspace_id' => $workspace->id,
            'user_id' => $invitee->id,
            'status' => 'active',
            'role' => 'editor',
        ]);
    }

    public function test_nonmember_cannot_invite(): void
    {
        [$owner, $invitee, $workspace] = $this->setupWorkspace();
        $intruder = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($intruder)->postJson(
            "/api/v1/workspaces/{$workspace->public_id}/team/invitations",
            ['email' => $invitee->email, 'role' => 'admin']
        )->assertForbidden();
    }

    public function test_subscription_seat_limit_includes_owner(): void
    {
        [$owner, $first, $workspace] = $this->setupWorkspace();
        $second = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($owner)->postJson(
            "/api/v1/workspaces/{$workspace->public_id}/team/invitations",
            ['email' => $first->email, 'role' => 'viewer']
        )->assertCreated();

        $this->actingAs($owner)->postJson(
            "/api/v1/workspaces/{$workspace->public_id}/team/invitations",
            ['email' => $second->email, 'role' => 'viewer']
        )->assertUnprocessable();
    }

    public function test_owner_membership_cannot_be_removed(): void
    {
        [$owner, $member, $workspace] = $this->setupWorkspace();
        $ownerMembership = $workspace->memberships()->where('user_id', $owner->id)->firstOrFail();

        $this->actingAs($owner)->deleteJson(
            "/api/v1/workspaces/{$workspace->public_id}/team/{$ownerMembership->id}"
        )->assertForbidden();
    }
}
