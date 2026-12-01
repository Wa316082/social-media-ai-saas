<?php

namespace Tests\Feature\Workspace;

use App\Enums\MembershipStatus;
use App\Enums\WorkspaceRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Customer workspace creation (Module 7 / docs 5.1 onboarding):
 * POST /api/v1/workspaces lets a signed-in user create a workspace
 * they own, instead of needing one made in the admin panel first.
 * The created workspace is returned in the same shape as
 * GET /workspaces/{id}, and the creator is its active Owner member.
 */
class WorkspaceCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_workspace(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/v1/workspaces', [
            'name' => 'Acme Social',
            'timezone' => 'Asia/Dhaka',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Acme Social')
            ->assertJsonPath('data.timezone', 'Asia/Dhaka')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonStructure(['data' => ['id', 'name', 'slug', 'timezone', 'status']]);

        $workspaceId = $response->json('data.id');
        $this->assertNotEmpty($workspaceId);

        $this->assertDatabaseHas('workspaces', [
            'public_id' => $workspaceId,
            'name' => 'Acme Social',
            'owner_id' => $owner->getKey(),
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('workspace_members', [
            'user_id' => $owner->getKey(),
            'role' => WorkspaceRole::Owner->value,
            'status' => MembershipStatus::Active->value,
        ]);

        // The new workspace shows up in the creator's own list, and
        // reads back in the same shape via GET /workspaces/{id}.
        $this->getJson('/api/v1/workspaces')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $workspaceId);

        $this->getJson('/api/v1/workspaces/' . $workspaceId)
            ->assertOk()
            ->assertJsonPath('data.name', 'Acme Social');
    }

    public function test_slug_is_auto_generated_and_unique_for_same_name(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $first = $this->postJson('/api/v1/workspaces', ['name' => 'Same Name'])
            ->assertCreated();
        $second = $this->postJson('/api/v1/workspaces', ['name' => 'Same Name'])
            ->assertCreated();

        $firstSlug = $first->json('data.slug');
        $secondSlug = $second->json('data.slug');

        $this->assertNotEmpty($firstSlug);
        $this->assertNotEmpty($secondSlug);
        $this->assertNotSame($firstSlug, $secondSlug);
        $this->assertStringStartsWith('same-name-', $firstSlug);
    }

    public function test_explicit_slug_is_used_when_given(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/workspaces', [
            'name' => 'My Brand',
            'slug' => 'my-brand',
        ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'my-brand');
    }

    public function test_duplicate_slug_is_rejected(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/workspaces', [
            'name' => 'First',
            'slug' => 'taken-slug',
        ])->assertCreated();

        $this->postJson('/api/v1/workspaces', [
            'name' => 'Second',
            'slug' => 'taken-slug',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_timezone_defaults_to_app_timezone_when_omitted(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/workspaces', ['name' => 'No Timezone'])
            ->assertCreated()
            ->assertJsonPath('data.timezone', config('app.timezone'));
    }

    public function test_invalid_timezone_is_rejected(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/workspaces', [
            'name' => 'Bad Zone',
            'timezone' => 'Not/AZone',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['timezone']);
    }

    public function test_name_is_required(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/workspaces', ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->postJson('/api/v1/workspaces', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_unauthenticated_user_cannot_create_a_workspace(): void
    {
        $this->postJson('/api/v1/workspaces', ['name' => 'Nope'])
            ->assertUnauthorized();
    }
}
