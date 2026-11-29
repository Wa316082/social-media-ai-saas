<?php

namespace App\Policies;

use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformPermission;
use App\Models\BillingInvoice;
use App\Models\User;

final class BillingInvoicePolicy
{
    private function permitted(User $user): bool
    {
        $access = app(PlatformAccessService::class);
        return $access->allows($user, PlatformPermission::ViewSubscriptions)
            || $access->allows($user, PlatformPermission::ViewFinancials);
    }
    public function viewAny(User $user): bool { return $this->permitted($user); }
    public function view(User $user, BillingInvoice $invoice): bool { return $this->permitted($user); }
    public function create(User $user): bool { return false; }
    public function update(User $user, BillingInvoice $invoice): bool { return false; }
    public function delete(User $user, BillingInvoice $invoice): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function restore(User $user, BillingInvoice $invoice): bool { return false; }
    public function restoreAny(User $user): bool { return false; }
    public function forceDelete(User $user, BillingInvoice $invoice): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function replicate(User $user, BillingInvoice $invoice): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
