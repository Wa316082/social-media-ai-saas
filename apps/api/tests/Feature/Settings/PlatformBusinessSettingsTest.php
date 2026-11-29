<?php

namespace Tests\Feature\Settings;

use App\Domain\Settings\Data\UpdatePlatformSettingsData;
use App\Domain\Settings\Services\PlatformSettingsService;
use App\Domain\Settings\SettingsCatalog;
use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Filament\Pages\BusinessSettings;
use App\Models\PlatformSetting;
use App\Models\PlatformSettingAudit;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlatformBusinessSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Avoid cache entries from another test while RefreshDatabase resets rows.
        config()->set('cache.default', 'array');
    }

    private function staff(array $permissions = [], PlatformRole $role = PlatformRole::Custom): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->platformStaff()->create([
            'role' => $role->value,
            'status' => PlatformStaffStatus::Active->value,
            'permissions' => $permissions,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        return $user;
    }

    private function input(array $overrides = []): array
    {
        $data = app(PlatformSettingsService::class)->all();
        return array_replace_recursive($data, $overrides);
    }

    public function test_all_six_settings_sections_are_seeded(): void
    {
        $this->assertSame(6, PlatformSetting::query()->count());
        $this->assertSame(SettingsCatalog::SECTIONS, PlatformSetting::query()->orderBy('id')->pluck('section')->all());
    }

    public function test_super_admin_can_read_business_settings_page(): void
    {
        $this->staff(role: PlatformRole::SuperAdmin);
        $this->get(BusinessSettings::getUrl())->assertOk();
    }

    public function test_updates_across_all_sections_are_audited(): void
    {
        $admin = $this->staff(role: PlatformRole::SuperAdmin);
        $service = app(PlatformSettingsService::class);
        $values = $this->input([
            'general' => ['business_name' => 'Orbit Social'],
            'billing' => ['default_currency' => 'SGD'],
            'ai' => ['daily_text_budget_usd_minor' => 2000],
            'social' => ['supported_platforms' => ['linkedin']],
            'notifications' => ['daily_summary_enabled' => true],
            'security' => ['staff_invite_ttl_hours' => 24],
        ]);

        $service->updateAll($values, $admin);

        $this->assertSame('Orbit Social', $service->section('general')['business_name']);
        $this->assertSame('SGD', $service->section('billing')['default_currency']);
        $this->assertSame(2000, $service->section('ai')['daily_text_budget_usd_minor']);
        $this->assertSame(['linkedin'], $service->section('social')['supported_platforms']);
        $this->assertTrue($service->section('notifications')['daily_summary_enabled']);
        $this->assertSame(24, $service->section('security')['staff_invite_ttl_hours']);
        $this->assertSame(6, PlatformSettingAudit::query()->count());
        $this->assertDatabaseHas('platform_setting_audits', ['section' => 'billing', 'actor_id' => $admin->id]);
    }

    public function test_unmodified_save_does_not_create_audit_records(): void
    {
        $admin = $this->staff(role: PlatformRole::SuperAdmin);
        $service = app(PlatformSettingsService::class);
        $service->updateAll($service->all(), $admin);
        $this->assertSame(0, PlatformSettingAudit::query()->count());
    }

    public function test_invalid_currency_rejects_entire_payload(): void
    {
        $admin = $this->staff(role: PlatformRole::SuperAdmin);
        $input = $this->input([
            'general' => ['business_name' => 'Should Not Save'],
            'billing' => ['default_currency' => 'INVALID'],
        ]);
        try {
            app(PlatformSettingsService::class)->updateAll($input, $admin);
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $e) {
            $this->assertDatabaseMissing('platform_settings', ['section' => 'general', 'updated_by' => $admin->id]);
            $this->assertSame(0, PlatformSettingAudit::query()->count());
        }
    }

    public function test_rejects_unrecognized_fields_instead_of_silently_ignoring_them(): void
    {
        $input = $this->input();
        $input['security']['make_everyone_super_admin'] = true;
        $this->expectException(ValidationException::class);
        UpdatePlatformSettingsData::fromArray($input);
    }

    public function test_rejects_unsafe_logo_paths(): void
    {
        $input = $this->input(['general' => ['logo_path' => '../../.env']]);
        $this->expectException(ValidationException::class);
        UpdatePlatformSettingsData::fromArray($input);
    }

    public function test_view_only_staff_can_read_but_cannot_save(): void
    {
        $staff = $this->staff(['view_settings']);
        $this->get(BusinessSettings::getUrl())->assertOk();
        $this->expectException(AuthorizationException::class);
        app(PlatformSettingsService::class)->updateAll($this->input(), $staff);
    }

    public function test_custom_manage_permission_allows_editing(): void
    {
        $staff = $this->staff(['manage_settings']);
        $data = $this->input(['general' => ['business_name' => 'Custom Operator']]);
        app(PlatformSettingsService::class)->updateAll($data, $staff);
        $this->assertSame('Custom Operator', app(PlatformSettingsService::class)->section('general')['business_name']);
    }

    public function test_suspended_staff_cannot_save(): void
    {
        $staff = $this->staff(['manage_settings']);
        $staff->platformStaff()->update(['status' => PlatformStaffStatus::Suspended->value]);
        $this->expectException(AuthorizationException::class);
        app(PlatformSettingsService::class)->updateAll($this->input(), $staff);
    }

    public function test_cache_is_invalidated_after_update(): void
    {
        $admin = $this->staff(role: PlatformRole::SuperAdmin);
        $service = app(PlatformSettingsService::class);
        $this->assertSame('USD', $service->section('billing')['default_currency']);
        $service->updateAll($this->input(['billing' => ['default_currency' => 'MYR']]), $admin);
        $this->assertSame('MYR', $service->section('billing')['default_currency']);
    }

    public function test_security_invite_expiry_must_be_in_range(): void
    {
        $input = $this->input(['security' => ['staff_invite_ttl_hours' => 999]]);
        $this->expectException(ValidationException::class);
        UpdatePlatformSettingsData::fromArray($input);
    }

    public function test_super_admin_can_save_business_settings_through_filament(): void
    {
        $this->staff(role: PlatformRole::SuperAdmin);

        Livewire::test(BusinessSettings::class)
            ->set('data.general.business_name', 'Filament Social Platform')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(
            'Filament Social Platform',
            app(PlatformSettingsService::class)->section('general')['business_name']
        );
    }

    public function test_regular_customer_cannot_open_settings_page(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($customer);

        $this->get(BusinessSettings::getUrl())->assertForbidden();
    }

}
