<?php

namespace App\Policies;

use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformPermission;
use App\Models\BillingRenewalOrder;
use App\Models\User;

final class BillingRenewalOrderPolicy
{
    public function viewAny(User $user): bool
    {
        $access = app(PlatformAccessService::class);
        return $access->allows($user, PlatformPermission::ViewSubscriptions)
            || $access->allows($user, PlatformPermission::ViewFinancials);
    }
    public function view(User $user, BillingRenewalOrder $record): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return false; }
    public function update(User $user, BillingRenewalOrder $record): bool { return false; }
    public function delete(User $user, BillingRenewalOrder $record): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function restore(User $user, BillingRenewalOrder $record): bool { return false; }
    public function restoreAny(User $user): bool { return false; }
    public function forceDelete(User $user, BillingRenewalOrder $record): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function replicate(User $user, BillingRenewalOrder $record): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
