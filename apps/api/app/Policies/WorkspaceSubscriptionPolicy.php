<?php

namespace App\Policies;

use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformPermission;
use App\Models\User;
use App\Models\WorkspaceSubscription;

class WorkspaceSubscriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return app(PlatformAccessService::class)->allows($user, PlatformPermission::ViewSubscriptions);
    }

    public function view(User $user, WorkspaceSubscription $subscription): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool { return false; }
    public function update(User $user, WorkspaceSubscription $subscription): bool { return false; }
    public function delete(User $user, WorkspaceSubscription $subscription): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function restore(User $user, WorkspaceSubscription $subscription): bool { return false; }
    public function forceDelete(User $user, WorkspaceSubscription $subscription): bool { return false; }
}
