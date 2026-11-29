<?php

namespace App\Domain\Settings;

use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class SettingsCatalog
{
    public const SECTIONS = ['general', 'billing', 'ai', 'social', 'notifications', 'security'];

    public const CURRENCIES = ['USD', 'SGD', 'MYR', 'AUD', 'BDT'];
    public const SOCIAL_PLATFORMS = ['facebook', 'instagram', 'linkedin', 'x', 'pinterest', 'tiktok', 'youtube'];

    public static function defaults(string $section): array
    {
        $email = (string) (config('mail.from.address') ?: 'support@example.test');

        return match ($section) {
            'general' => [
                'business_name' => (string) config('app.name', 'Social AI SaaS'),
                'legal_name' => null,
                'support_email' => $email,
                'support_phone' => null,
                'website_url' => null,
                'business_timezone' => 'UTC',
                'logo_path' => null,
            ],
            'billing' => [
                'default_currency' => 'USD',
                'billing_contact_email' => $email,
                'invoice_prefix' => 'SAAS',
                'invoice_due_days' => 14,
                'default_trial_days' => 0,
                'payment_grace_days' => 3,
            ],
            'ai' => [
                'text_provider' => 'disabled',
                'image_provider' => 'disabled',
                'preferred_text_model' => null,
                'preferred_image_model' => null,
                'daily_text_budget_usd_minor' => 0,
                'daily_image_budget_usd_minor' => 0,
                'generation_retry_limit' => 2,
            ],
            'social' => [
                'supported_platforms' => [],
                'default_schedule_timezone' => 'UTC',
                'max_schedule_days' => 180,
                'publishing_retry_limit' => 3,
                'approval_required_by_default' => false,
            ],
            'notifications' => [
                'admin_alert_email' => $email,
                'failed_payment_alerts' => true,
                'failed_publish_alerts' => true,
                'daily_summary_enabled' => false,
                'daily_summary_hour_utc' => 9,
            ],
            'security' => [
                'staff_invite_ttl_hours' => 48,
                'security_contact_email' => $email,
                'audit_retention_days' => 365,
            ],
            default => throw new InvalidArgumentException("Unknown settings section: {$section}"),
        };
    }

    public static function allDefaults(): array
    {
        $values = [];
        foreach (self::SECTIONS as $section) {
            $values[$section] = self::defaults($section);
        }
        return $values;
    }

    public static function rules(): array
    {
        return [
            'general.business_name' => ['required', 'string', 'min:2', 'max:120'],
            'general.legal_name' => ['nullable', 'string', 'max:180'],
            'general.support_email' => ['required', 'email:rfc', 'max:254'],
            'general.support_phone' => ['nullable', 'string', 'max:40'],
            'general.website_url' => ['nullable', 'url', 'max:255', 'starts_with:https://'],
            'general.business_timezone' => ['required', 'timezone'],
            'general.logo_path' => [
                'nullable', 'string', 'max:255',
                'regex:/^platform\/branding\/[a-zA-Z0-9_.-]+\.(png|jpe?g|webp)$/i',
            ],
            'billing.default_currency' => ['required', Rule::in(self::CURRENCIES)],
            'billing.billing_contact_email' => ['required', 'email:rfc', 'max:254'],
            'billing.invoice_prefix' => ['required', 'regex:/^[A-Z][A-Z0-9-]{1,11}$/'],
            'billing.invoice_due_days' => ['required', 'integer', 'between:0,90'],
            'billing.default_trial_days' => ['required', 'integer', 'between:0,365'],
            'billing.payment_grace_days' => ['required', 'integer', 'between:0,30'],
            'ai.text_provider' => ['required', Rule::in(['disabled', 'openai'])],
            'ai.image_provider' => ['required', Rule::in(['disabled', 'openai'])],
            'ai.preferred_text_model' => ['nullable', 'string', 'max:120', 'regex:/^[a-zA-Z0-9._:\/-]+$/'],
            'ai.preferred_image_model' => ['nullable', 'string', 'max:120', 'regex:/^[a-zA-Z0-9._:\/-]+$/'],
            'ai.daily_text_budget_usd_minor' => ['required', 'integer', 'between:0,100000000'],
            'ai.daily_image_budget_usd_minor' => ['required', 'integer', 'between:0,100000000'],
            'ai.generation_retry_limit' => ['required', 'integer', 'between:0,5'],
            'social.supported_platforms' => ['present', 'array', 'max:7'],
            'social.supported_platforms.*' => ['required', 'string', 'distinct', Rule::in(self::SOCIAL_PLATFORMS)],
            'social.default_schedule_timezone' => ['required', 'timezone'],
            'social.max_schedule_days' => ['required', 'integer', 'between:1,365'],
            'social.publishing_retry_limit' => ['required', 'integer', 'between:0,10'],
            'social.approval_required_by_default' => ['required', 'boolean'],
            'notifications.admin_alert_email' => ['required', 'email:rfc', 'max:254'],
            'notifications.failed_payment_alerts' => ['required', 'boolean'],
            'notifications.failed_publish_alerts' => ['required', 'boolean'],
            'notifications.daily_summary_enabled' => ['required', 'boolean'],
            'notifications.daily_summary_hour_utc' => ['required', 'integer', 'between:0,23'],
            'security.staff_invite_ttl_hours' => ['required', 'integer', 'between:1,72'],
            'security.security_contact_email' => ['required', 'email:rfc', 'max:254'],
            'security.audit_retention_days' => ['required', 'integer', 'between:30,3650'],
        ];
    }
}
