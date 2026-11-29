<?php

namespace App\Domain\Settings\Data;

use App\Domain\Settings\SettingsCatalog;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class UpdatePlatformSettingsData
{
    private function __construct(public array $sections) {}

    public static function fromArray(array $input): self
    {
        foreach (SettingsCatalog::SECTIONS as $section) {
            if (!isset($input[$section]) || !is_array($input[$section])) {
                throw ValidationException::withMessages([
                    $section => 'The settings section must be provided as an object.',
                ]);
            }
            $allowed = array_keys(SettingsCatalog::defaults($section));
            $unknown = array_diff(array_keys($input[$section]), $allowed);
            if ($unknown !== []) {
                throw ValidationException::withMessages([
                    $section => 'Unsupported keys: ' . implode(', ', $unknown),
                ]);
            }
        }

        $unknownSections = array_diff(array_keys($input), SettingsCatalog::SECTIONS);
        if ($unknownSections !== []) {
            throw ValidationException::withMessages([
                'settings' => 'Unsupported sections: ' . implode(', ', $unknownSections),
            ]);
        }

        // Filament text inputs hydrate empty optional strings as ''.
        foreach (['legal_name', 'support_phone', 'website_url', 'logo_path'] as $key) {
            if (($input['general'][$key] ?? null) === '') {
                $input['general'][$key] = null;
            }
        }
        foreach (['preferred_text_model', 'preferred_image_model'] as $key) {
            if (($input['ai'][$key] ?? null) === '') {
                $input['ai'][$key] = null;
            }
        }
        foreach (['support_email'] as $key) {
            if (is_string($input['general'][$key] ?? null)) {
                $input['general'][$key] = strtolower(trim($input['general'][$key]));
            }
        }
        foreach ([['billing','billing_contact_email'], ['notifications','admin_alert_email'], ['security','security_contact_email']] as [$section,$key]) {
            if (is_string($input[$section][$key] ?? null)) {
                $input[$section][$key] = strtolower(trim($input[$section][$key]));
            }
        }
        if (is_string($input['billing']['invoice_prefix'] ?? null)) {
            $input['billing']['invoice_prefix'] = strtoupper(trim($input['billing']['invoice_prefix']));
        }

        $validated = Validator::make($input, SettingsCatalog::rules())->validate();

        // Normalize types before comparing or saving JSON payloads.
        foreach (['invoice_due_days', 'default_trial_days', 'payment_grace_days'] as $key) {
            $validated['billing'][$key] = (int) $validated['billing'][$key];
        }
        foreach (['daily_text_budget_usd_minor', 'daily_image_budget_usd_minor', 'generation_retry_limit'] as $key) {
            $validated['ai'][$key] = (int) $validated['ai'][$key];
        }
        foreach (['max_schedule_days', 'publishing_retry_limit'] as $key) {
            $validated['social'][$key] = (int) $validated['social'][$key];
        }
        $validated['social']['approval_required_by_default'] = (bool) $validated['social']['approval_required_by_default'];
        foreach (['failed_payment_alerts', 'failed_publish_alerts', 'daily_summary_enabled'] as $key) {
            $validated['notifications'][$key] = (bool) $validated['notifications'][$key];
        }
        $validated['notifications']['daily_summary_hour_utc'] = (int) $validated['notifications']['daily_summary_hour_utc'];
        foreach (['staff_invite_ttl_hours', 'audit_retention_days'] as $key) {
            $validated['security'][$key] = (int) $validated['security'][$key];
        }
        $validated['social']['supported_platforms'] = array_values($validated['social']['supported_platforms']);

        foreach (SettingsCatalog::SECTIONS as $section) {
            // Retain nullable/default keys even when Filament omits empty fields.
            $validated[$section] = array_replace(
                SettingsCatalog::defaults($section),
                $validated[$section] ?? [],
            );
        }

        return new self($validated);
    }
}
