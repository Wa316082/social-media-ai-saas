<?php

namespace App\Providers;

use App\Models\PlatformStaff;
use App\Policies\PlatformStaffPolicy;
use Illuminate\Support\ServiceProvider;
use App\Domain\Administration\Services\PlatformAccessService;
use App\Enums\PlatformPermission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use App\Models\Plan;
use App\Policies\PlanPolicy;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Plan::class, PlanPolicy::class, PlatformStaff::class, PlatformStaffPolicy::class);
        foreach (PlatformPermission::cases() as $permission) {
            Gate::define(
                $permission->ability(),
                fn (User $user): bool =>
                app(PlatformAccessService::class)->allows($user, $permission)
            );
        }
    }
}
