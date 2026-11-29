<?php
namespace Tests\Feature\Administration;

use App\Domain\Administration\Data\StaffAccountData;
use App\Domain\Administration\Services\PlatformStaffManagementService;
use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Filament\Resources\PlatformStaff\PlatformStaffResource;
use App\Mail\PlatformStaffInvitationMail;
use App\Models\PlatformStaff;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlatformStaffManagementTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->platformStaff()->create([
            'role' => PlatformRole::SuperAdmin->value,
            'status' => PlatformStaffStatus::Active->value,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        return $user;
    }

    private function data(array $overrides = []): StaffAccountData
    {
        return StaffAccountData::fromArray(array_replace([
            'name' => 'Account Manager',
            'email' => 'account.manager@example.test',
            'role' => PlatformRole::Custom->value,
            'status' => PlatformStaffStatus::Active->value,
            'permissions' => ['view_plans', 'manage_plans'],
        ], $overrides), creating: true);
    }

    public function test_super_admin_can_invite_staff_without_sharing_a_password(): void
    {
        Mail::fake();
        $owner = $this->superAdmin();
        $staff = app(PlatformStaffManagementService::class)->create($this->data(), $owner);
        $this->assertDatabaseHas('platform_staff', ['id' => $staff->id, 'role' => 'custom']);
        $this->assertNull($staff->user->email_verified_at);
        $this->assertSame(['view_plans', 'manage_plans'], $staff->permissions);
        $this->assertFalse($staff->user->canAccessPanel(Filament::getPanel('admin')));
        Mail::assertSent(PlatformStaffInvitationMail::class, 1);
    }

    public function test_invitation_acceptance_verifies_email_and_enables_selected_permissions(): void
    {
        Mail::fake();
        $owner = $this->superAdmin();
        $staff = app(PlatformStaffManagementService::class)->create($this->data(), $owner);
        Mail::assertSent(PlatformStaffInvitationMail::class, 1);
        $mail = Mail::sent(PlatformStaffInvitationMail::class)->first();
        $password = 'Secure!Passphrase2026#';
        $this->post($mail->invitationUrl, [
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect('/admin/login');
        $user = $staff->user()->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue(Gate::forUser($user)->allows('platform.manage_plans'));
        $this->assertFalse(Gate::forUser($user)->allows('platform.manage_customers'));
        $this->assertFalse(Gate::forUser($user)->allows('platform.manage_staff'));
    }

    public function test_suspension_and_permission_revocation_take_effect_immediately(): void
    {
        Mail::fake();
        $owner = $this->superAdmin();
        $staff = app(PlatformStaffManagementService::class)->create($this->data(), $owner);
        // The user's email is verified by invitation in production.
        $staff->user->forceFill(['email_verified_at' => now()])->save();
        $user = $staff->user()->firstOrFail();
        $this->assertTrue(Gate::forUser($user)->allows('platform.manage_plans'));
        app(PlatformStaffManagementService::class)->update($staff, StaffAccountData::fromArray([
            'name' => 'Account Manager', 'role' => 'custom', 'status' => 'active',
            'permissions' => ['view_plans'],
        ], creating: false), $owner);
        $this->assertFalse(Gate::forUser($user)->allows('platform.manage_plans'));
        $this->assertTrue(Gate::forUser($user)->allows('platform.view_plans'));
        app(PlatformStaffManagementService::class)->update($staff, StaffAccountData::fromArray([
            'name' => 'Account Manager', 'role' => 'custom', 'status' => 'suspended',
            'permissions' => ['view_plans'],
        ], creating: false), $owner);
        $this->assertFalse($user->canAccessPanel(Filament::getPanel('admin')));
        $this->assertFalse(Gate::forUser($user)->allows('platform.view_plans'));
    }

    public function test_non_super_admin_cannot_manage_staff(): void
    {
        $this->superAdmin();
        $support = User::factory()->create(['email_verified_at' => now()]);
        $support->platformStaff()->create([
            'role' => PlatformRole::Support->value,
            'status' => PlatformStaffStatus::Active->value,
        ]);
        $this->actingAs($support);
        $this->get(PlatformStaffResource::getUrl('index'))->assertForbidden();
        Mail::fake();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(PlatformStaffManagementService::class)->create($this->data(), $support);
    }

    public function test_view_only_plan_permission_cannot_create_plan(): void
    {
        Mail::fake();
        $owner = $this->superAdmin();
        $staff = app(PlatformStaffManagementService::class)->create(
            $this->data(['permissions' => ['view_plans']]), $owner
        );
        $staff->user->forceFill(['email_verified_at' => now()])->save();
        $user = $staff->user()->firstOrFail();
        $this->actingAs($user);
        $this->get(\App\Filament\Resources\Plans\PlanResource::getUrl('index'))->assertOk();
        $this->get(\App\Filament\Resources\Plans\PlanResource::getUrl('create'))->assertForbidden();
    }

    public function test_invitation_cannot_be_reused(): void
    {
        Mail::fake();
        $owner = $this->superAdmin();
        app(PlatformStaffManagementService::class)->create($this->data(), $owner);
        $url = Mail::sent(PlatformStaffInvitationMail::class)->first()->invitationUrl;
        $payload = [
            'password' => 'Secure!Passphrase2026#',
            'password_confirmation' => 'Secure!Passphrase2026#',
        ];
        $this->post($url, $payload)->assertRedirect('/admin/login');
        $this->post($url, $payload)->assertStatus(410);
    }

    public function test_cannot_assign_super_admin_or_staff_management_permissions(): void
    {
        $this->expectException(ValidationException::class);
        $this->data(['permissions' => ['manage_staff']]);
    }

    public function test_super_admin_role_is_not_editable_via_staff_screen(): void
    {
        $owner = $this->superAdmin();
        $this->assertFalse(Gate::forUser($owner)->allows('update', $owner->platformStaff));
    }

    public function test_legacy_roles_keep_defaults_until_explicit_permissions_are_saved(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->platformStaff()->create([
            'role' => PlatformRole::Operations->value,
            'status' => PlatformStaffStatus::Active->value,
            // Deliberately no permissions column: legacy NULL fallback.
        ]);
        $this->assertTrue(Gate::forUser($user)->allows('platform.manage_workspaces'));
        $this->assertFalse(Gate::forUser($user)->allows('platform.manage_plans'));
    }
}
