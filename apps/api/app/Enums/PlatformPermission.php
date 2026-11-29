<?php
namespace App\Enums;

enum PlatformPermission: string
{
    case ViewCustomers = 'view_customers';
    case ManageCustomers = 'manage_customers';
    case ViewWorkspaces = 'view_workspaces';
    case ManageWorkspaces = 'manage_workspaces';
    case ViewSubscriptions = 'view_subscriptions';
    case ManageSubscriptions = 'manage_subscriptions';
    case ViewPlans = 'view_plans';
    case ManagePlans = 'manage_plans';
    case ViewFinancials = 'view_financials';
    case ViewIntegrations = 'view_integrations';
    case ManageIntegrations = 'manage_integrations';
    case ViewAi = 'view_ai';
    case ManageAi = 'manage_ai';
    case ViewPublishing = 'view_publishing';
    case ManagePublishing = 'manage_publishing';
    case ViewSettings = 'view_settings';
    case ManageSettings = 'manage_settings';
    case ManageStaff = 'manage_staff';

    public function ability(): string { return 'platform.' . $this->value; }

    // Granting management implies permission to see the corresponding module.
    public function impliedBy(): ?self
    {
        return match ($this) {
            self::ViewCustomers => self::ManageCustomers,
            self::ViewWorkspaces => self::ManageWorkspaces,
            self::ViewSubscriptions => self::ManageSubscriptions,
            self::ViewPlans => self::ManagePlans,
            self::ViewIntegrations => self::ManageIntegrations,
            self::ViewAi => self::ManageAi,
            self::ViewPublishing => self::ManagePublishing,
            self::ViewSettings => self::ManageSettings,
            default => null,
        };
    }
}
