<?php
namespace App\Policies;

use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformPermission;
use App\Models\Plan;
use App\Models\User;

class PlanPolicy
{
    private function can(User $user, PlatformPermission $permission): bool
    {
        return app(PlatformAccessService::class)->allows($user, $permission);
    }
    public function viewAny(User $user): bool { return $this->can($user, PlatformPermission::ViewPlans) || $this->can($user, PlatformPermission::ManagePlans); }
    public function view(User $user, Plan $plan): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return $this->can($user, PlatformPermission::ManagePlans); }
    public function update(User $user, Plan $plan): bool { return false; }
    public function delete(User $user, Plan $plan): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function restore(User $user, Plan $plan): bool { return false; }
    public function restoreAny(User $user): bool { return false; }
    public function forceDelete(User $user, Plan $plan): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function replicate(User $user, Plan $plan): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
