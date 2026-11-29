<?php

namespace Tests\Feature\Administration;

use App\Domain\Tenancy\Services\WorkspaceProvisioningService;
use App\Enums\PlatformPermission;
use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createStaff(
        PlatformRole $role,
        PlatformStaffStatus $status = PlatformStaffStatus::Active,
        bool $verified = true
    ): User {
        $user = User::factory()->create([
            'email_verified_at' => $verified ? now() : null,
        ]);

        $user->platformStaff()->create([
            'role' => $role->value,
            'status' => $status->value,
        ]);

        return $user;
    }

    public function test_customer_cannot_access_admin_panel(): void
    {
        $customer = User::factory()->create();

        app(WorkspaceProvisioningService::class)
            ->create($customer, 'Customer Company');

        $this->assertFalse(
            $customer->canAccessPanel(
                Filament::getPanel('admin')
            )
        );

        $this->actingAs($customer)
            ->get('/admin')
            ->assertForbidden();
    }



    public function test_super_admin_can_access_panel(): void
    {
        $admin = $this->createStaff(
            PlatformRole::SuperAdmin
        );

        $panel = Filament::getPanel('admin');

        $staff = $admin->platformStaff()->first();

        $serviceAccess = app(
            \App\Domain\Administration\Services\PlatformAccessService::class
        )->canAccessAdminPanel($admin);

        $panelAccess = $admin->canAccessPanel($panel);

        $debug = [
            'panel_id' => $panel->getId(),
            'email_verified' => $admin->email_verified_at !== null,
            'staff_exists' => $staff !== null,
            'staff_role' => $staff?->role instanceof PlatformRole
                ? $staff->role->value
                : $staff?->role,
            'staff_status' => $staff?->status instanceof PlatformStaffStatus
                ? $staff->status->value
                : $staff?->status,
            'service_access' => $serviceAccess,
            'panel_access' => $panelAccess,
        ];

        $this->assertTrue(
            $panelAccess,
            'Admin authorization failed: ' .
            json_encode($debug, JSON_PRETTY_PRINT)
        );
    }



    public function test_unverified_staff_cannot_access(): void
    {
        $admin = $this->createStaff(
            PlatformRole::SuperAdmin,
            PlatformStaffStatus::Active,
            false
        );

        $this->assertFalse(
            $admin->canAccessPanel(
                Filament::getPanel('admin')
            )
        );
    }

    public function test_suspended_staff_cannot_access(): void
    {
        $admin = $this->createStaff(
            PlatformRole::SuperAdmin,
            PlatformStaffStatus::Suspended
        );

        $this->assertFalse(
            $admin->canAccessPanel(
                Filament::getPanel('admin')
            )
        );

        $this->assertFalse(
            Gate::forUser($admin)->allows(
                PlatformPermission::ManageStaff->ability()
            )
        );
    }

    public function test_support_role_cannot_manage_customers(): void
    {
        $support = $this->createStaff(
            PlatformRole::Support
        );

        $this->assertTrue(
            Gate::forUser($support)->allows(
                PlatformPermission::ViewCustomers->ability()
            )
        );

        $this->assertFalse(
            Gate::forUser($support)->allows(
                PlatformPermission::ManageCustomers->ability()
            )
        );
    }

    public function test_finance_role_has_limited_access(): void
    {
        $finance = $this->createStaff(
            PlatformRole::Finance
        );

        $this->assertTrue(
            Gate::forUser($finance)->allows(
                PlatformPermission::ViewFinancials->ability()
            )
        );

        $this->assertFalse(
            Gate::forUser($finance)->allows(
                PlatformPermission::ManageStaff->ability()
            )
        );
    }

    public function test_operations_cannot_manage_plans(): void
    {
        $operations = $this->createStaff(
            PlatformRole::Operations
        );

        $this->assertTrue(
            Gate::forUser($operations)->allows(
                PlatformPermission::ManageWorkspaces->ability()
            )
        );

        $this->assertFalse(
            Gate::forUser($operations)->allows(
                PlatformPermission::ManagePlans->ability()
            )
        );
    }

    public function test_platform_admin_does_not_bypass_tenant_access(): void
    {
        $admin = $this->createStaff(
            PlatformRole::SuperAdmin
        );

        $customer = User::factory()->create();

        $workspace = app(
            WorkspaceProvisioningService::class
        )->create($customer, 'Private Customer');

        $this->actingAs($admin)
            ->getJson(
                '/api/v1/workspaces/' . $workspace->public_id
            )
            ->assertForbidden();
    }

    public function test_suspension_revokes_existing_access(): void
    {
        $admin = $this->createStaff(
            PlatformRole::SuperAdmin
        );

        $this->assertTrue(
            $admin->canAccessPanel(
                Filament::getPanel('admin')
            )
        );

        $admin->platformStaff()->update([
            'status' => PlatformStaffStatus::Suspended->value,
        ]);

        $this->assertFalse(
            $admin->canAccessPanel(
                Filament::getPanel('admin')
            )
        );
    }
}

