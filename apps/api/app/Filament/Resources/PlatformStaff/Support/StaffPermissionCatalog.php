<?php
namespace App\Filament\Resources\PlatformStaff\Support;

use App\Enums\PlatformPermission;
use App\Enums\PlatformRole;

final class StaffPermissionCatalog
{
    public static function options(): array
    {
        return [
            'view_customers' => 'Customers — View',
            'manage_customers' => 'Customers — Manage',
            'view_workspaces' => 'Workspaces — View',
            'manage_workspaces' => 'Workspaces — Manage',
            'view_subscriptions' => 'Subscriptions — View',
            'manage_subscriptions' => 'Subscriptions — Manage',
            'view_plans' => 'Subscription Plans — View',
            'manage_plans' => 'Subscription Plans — Manage',
            'view_financials' => 'Finance & Reports — View',
            'view_integrations' => 'Integrations — View',
            'manage_integrations' => 'Integrations — Manage',
            'view_ai' => 'AI Management — View (future module)',
            'manage_ai' => 'AI Management — Manage (future module)',
            'view_publishing' => 'Social Publishing — View (future module)',
            'manage_publishing' => 'Social Publishing — Manage (future module)',
            'view_settings' => 'Business Settings — View (future module)',
            'manage_settings' => 'Business Settings — Manage (future module)',
        ];
    }

    public static function preset(?string $role): array
    {
        $enum = $role ? PlatformRole::tryFrom($role) : null;
        if ($enum === null || $enum === PlatformRole::SuperAdmin) {
            return [];
        }
        return array_values(array_map(
            fn (PlatformPermission $permission): string => $permission->value,
            array_filter(PlatformPermission::cases(), fn (PlatformPermission $permission): bool =>
                $permission !== PlatformPermission::ManageStaff && $enum->allows($permission)),
        ));
    }
}
