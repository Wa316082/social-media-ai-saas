<?php
namespace App\Domain\Administration\Services;

use App\Enums\PlatformPermission;
use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Models\PlatformStaff;
use App\Models\User;

final class PlatformAccessService
{
    public function canAccessAdminPanel(User $user): bool
    {
        return $this->authorizedStaff($user) !== null;
    }

    public function isSuperAdmin(User $user): bool
    {
        return $this->authorizedStaff($user)?->role === PlatformRole::SuperAdmin;
    }

    public function allows(User $user, PlatformPermission $permission): bool
    {
        $staff = $this->authorizedStaff($user);
        if ($staff === null) {
            return false;
        }
        if ($staff->role === PlatformRole::SuperAdmin) {
            return true;
        }
        // Non-super-admin staff must never grant administrative powers to others.
        if ($permission === PlatformPermission::ManageStaff) {
            return false;
        }
        // Explicitly saved grants take precedence. Empty array means no access.
        // NULL intentionally preserves earlier role defaults during the migration.
        $implied = $permission->impliedBy();
        if ($staff->permissions !== null) {
            return in_array($permission->value, $staff->permissions, true)
                || ($implied !== null && in_array($implied->value, $staff->permissions, true));
        }
        return $staff->role->allows($permission)
            || ($implied !== null && $staff->role->allows($implied));
    }

    private function authorizedStaff(User $user): ?PlatformStaff
    {
        if ($user->email_verified_at === null) {
            return null;
        }
        // Read each time to make suspension / permission revocation effective immediately.
        $staff = $user->platformStaff()->first();
        if ($staff === null || $staff->status !== PlatformStaffStatus::Active) {
            return null;
        }
        return $staff->role instanceof PlatformRole ? $staff : null;
    }
}
