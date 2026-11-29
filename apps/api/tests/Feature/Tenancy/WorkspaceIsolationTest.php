<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Services\WorkspaceProvisioningService;
use App\Enums\MembershipStatus;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(
        User $owner,
        string $name
    ): Workspace {
        return app(WorkspaceProvisioningService::class)
            ->create($owner, $name);
    }

    public function test_workspace_creation_assigns_owner(): void
    {
        $owner = User::factory()->create();

        $workspace = $this->createWorkspace(
            $owner,
            'Test Company'
        );

        $this->assertEquals(
            $owner->id,
            $workspace->owner_id
        );

        $this->assertNotEmpty($workspace->public_id);

        $this->assertDatabaseHas('workspace_members', [
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'role' => WorkspaceRole::Owner->value,
            'status' => MembershipStatus::Active->value,
        ]);
    }

    public function test_owner_can_view_own_workspace(): void
    {
        $this->withoutExceptionHandling();

        $owner = User::factory()->create();

        $workspace = $this->createWorkspace(
            $owner,
            'Company A'
        );

        Sanctum::actingAs($owner);

        $this->getJson(
            '/api/v1/workspaces/' . $workspace->public_id
        )
            ->assertOk()
            ->assertJsonPath(
                'data.id',
                $workspace->public_id
            );
    }

    public function test_user_cannot_view_another_workspace(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $workspace = $this->createWorkspace(
            $owner,
            'Private Company'
        );

        Sanctum::actingAs($stranger);

        $this->getJson(
            '/api/v1/workspaces/' . $workspace->public_id
        )->assertForbidden();
    }

    public function test_workspace_list_is_tenant_scoped(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $workspaceA = $this->createWorkspace(
            $ownerA,
            'Company A'
        );

        $workspaceB = $this->createWorkspace(
            $ownerB,
            'Company B'
        );

        Sanctum::actingAs($ownerA);

        $response = $this->getJson(
            '/api/v1/workspaces'
        );

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $workspaceA->public_id
            );

        $response->assertDontSee(
            $workspaceB->public_id
        );
    }

    public function test_suspended_member_cannot_access_workspace(): void
    {
        $owner = User::factory()->create();

        $workspace = $this->createWorkspace(
            $owner,
            'Suspended Workspace'
        );

        $workspace->memberships()
            ->where('user_id', $owner->id)
            ->update([
                'status' => MembershipStatus::Suspended->value,
            ]);

        Sanctum::actingAs($owner);

        $this->getJson(
            '/api/v1/workspaces/' . $workspace->public_id
        )->assertForbidden();
    }

    public function test_viewer_cannot_update_workspace(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = $this->createWorkspace(
            $owner,
            'Company A'
        );

        $workspace->memberships()->create([
            'user_id' => $viewer->id,
            'role' => WorkspaceRole::Viewer->value,
            'status' => MembershipStatus::Active->value,
            'joined_at' => now(),
        ]);

        $this->assertFalse(
            Gate::forUser($viewer)->allows('update', $workspace)
        );

        $this->assertTrue(
            Gate::forUser($owner)->allows('update', $workspace)
        );
    }

    public function test_unauthenticated_user_cannot_list_workspaces(): void
    {
        $this->getJson('/api/v1/workspaces')->assertUnauthorized();
    }
}
