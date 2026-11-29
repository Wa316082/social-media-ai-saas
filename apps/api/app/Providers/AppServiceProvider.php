<?php

namespace App\Providers;

use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Domain\Billing\SslCommerz\Gateways\HttpSslCommerzGateway;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\PlatformStaff;
use App\Policies\BillingSslcommerzFulfillmentPolicy;
use App\Policies\PlatformStaffPolicy;
use Illuminate\Support\ServiceProvider;
use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformPermission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use App\Models\Plan;
use App\Policies\PlanPolicy;
use App\Models\WorkspaceSubscription;
use App\Policies\WorkspaceSubscriptionPolicy;
use App\Models\BillingInvoice;
use App\Policies\BillingInvoicePolicy;
use App\Models\BillingRenewalOrder;
use App\Policies\BillingRenewalOrderPolicy;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SslCommerzGateway::class, HttpSslCommerzGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(
            Plan::class,
            PlanPolicy::class,
            PlatformStaff::class,
            PlatformStaffPolicy::class,
            WorkspaceSubscription::class,
            WorkspaceSubscriptionPolicy::class,
            BillingSslcommerzFulfillment::class,
            BillingSslcommerzFulfillmentPolicy::class,
            BillingInvoice::class,
            BillingInvoicePolicy::class,
            BillingRenewalOrder::class,
            BillingRenewalOrderPolicy::class
        );
        foreach (PlatformPermission::cases() as $permission) {
            Gate::define(
                $permission->ability(),
                fn (User $user): bool =>
                app(PlatformAccessService::class)->allows($user, $permission)
            );
        }
    }
}
