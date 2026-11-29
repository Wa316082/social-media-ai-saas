<?php
namespace App\Policies;

use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformRole;
use App\Models\PlatformStaff;
use App\Models\User;

class PlatformStaffPolicy
{
    private function superAdmin(User $user): bool
    {
        return app(PlatformAccessService::class)->isSuperAdmin($user);
    }

    public function viewAny(User $user): bool { return $this->superAdmin($user); }
    public function view(User $user, PlatformStaff $staff): bool { return $this->superAdmin($user); }
    public function create(User $user): bool { return $this->superAdmin($user); }
    public function update(User $user, PlatformStaff $staff): bool
    {
        return $this->superAdmin($user) && $staff->role !== PlatformRole::SuperAdmin;
    }
    public function delete(User $user, PlatformStaff $staff): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function forceDelete(User $user, PlatformStaff $staff): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function restore(User $user, PlatformStaff $staff): bool { return false; }
    public function restoreAny(User $user): bool { return false; }
    public function replicate(User $user, PlatformStaff $staff): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
