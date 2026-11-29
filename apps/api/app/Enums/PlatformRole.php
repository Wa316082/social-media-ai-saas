<?php
namespace App\Enums;

enum PlatformRole: string
{
    case SuperAdmin = 'super_admin';
    case Operations = 'operations';
    case Support = 'support';
    case Finance = 'finance';
    case Custom = 'custom';

    public function allows(PlatformPermission $permission): bool
    {
        return match ($this) {
            self::SuperAdmin => true,
            self::Operations => in_array($permission, [
                PlatformPermission::ViewCustomers, PlatformPermission::ManageCustomers,
                PlatformPermission::ViewWorkspaces, PlatformPermission::ManageWorkspaces,
                PlatformPermission::ViewSubscriptions, PlatformPermission::ManageIntegrations,
            ], true),
            self::Support => in_array($permission, [
                PlatformPermission::ViewCustomers, PlatformPermission::ViewWorkspaces,
            ], true),
            self::Finance => in_array($permission, [
                PlatformPermission::ViewSubscriptions, PlatformPermission::ManageSubscriptions,
                PlatformPermission::ViewFinancials,
            ], true),
            self::Custom => false,
        };
    }
}
