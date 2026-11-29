<?php

namespace App\Filament\Pages;

use App\Domain\Settings\Services\PlatformSettingsService;
use App\Domain\Settings\SettingsCatalog;
use App\Enums\PlatformPermission;
use App\Models\User;
use App\Models\PlatformSettingAudit;
use Illuminate\Database\Eloquent\Collection;
use BackedEnum;
use DateTimeZone;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class BusinessSettings extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static string | UnitEnum | null $navigationGroup = 'Platform Settings';
    protected static ?string $navigationLabel = 'Business Settings';
    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.business-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows(PlatformPermission::ViewSettings->ability());
    }

    public function getTitle(): string
    {
        return 'Platform Business Settings';
    }

    public function getSubheading(): ?string
    {
        return 'Configure your SaaS brand, commercial defaults and future integration policies.';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(app(PlatformSettingsService::class)->all());
    }

    public function form(Schema $schema): Schema
    {
        $readOnly = fn (): bool => Gate::denies(PlatformPermission::ManageSettings->ability());
        $zones = DateTimeZone::listIdentifiers();
        $timezoneOptions = array_combine($zones, $zones);

        return $schema
            ->components([
                Tabs::make('Platform settings')
                    ->tabs([
                        Tab::make('General')
                            ->icon('heroicon-o-building-office-2')
                            ->schema([
                                Section::make('Business identity')
                                    ->description('Brand and public-facing information.')
                                    ->schema([
                                        TextInput::make('general.business_name')->label('SaaS business name')
                                            ->required()->maxLength(120)->disabled($readOnly),
                                        TextInput::make('general.legal_name')->label('Registered legal name')
                                            ->maxLength(180)->disabled($readOnly),
                                        TextInput::make('general.website_url')->label('Website (HTTPS)')
                                            ->url()->maxLength(255)->placeholder('https://example.com')->disabled($readOnly),
                                        Select::make('general.business_timezone')->label('Reporting timezone')
                                            ->options($timezoneOptions)->searchable()->native(false)->required()->disabled($readOnly),
                                        FileUpload::make('general.logo_path')->label('Admin brand logo')
                                            ->disk('public')->directory('platform/branding')->visibility('public')
                                            ->image()->acceptedFileTypes(['image/png','image/jpeg','image/webp'])
                                            ->maxSize(2048)->imagePreviewHeight('100')->disabled($readOnly)
                                            ->helperText('PNG, JPG or WebP, up to 2 MB. Requires php artisan storage:link.')
                                            ->columnSpanFull(),
                                    ])->columns(2),
                                Section::make('Support contacts')->schema([
                                    TextInput::make('general.support_email')->email()->required()->maxLength(254)->disabled($readOnly),
                                    TextInput::make('general.support_phone')->tel()->maxLength(40)->disabled($readOnly),
                                ])->columns(2),
                            ]),
                        Tab::make('Billing')
                            ->icon('heroicon-o-credit-card')
                            ->schema([
                                Section::make('Billing defaults')
                                    ->description('Defaults for future subscription and invoice workflows. Existing plan prices remain unchanged.')
                                    ->schema([
                                        Select::make('billing.default_currency')->options(array_combine(SettingsCatalog::CURRENCIES, SettingsCatalog::CURRENCIES))->required()->native(false)->disabled($readOnly),
                                        TextInput::make('billing.invoice_prefix')->required()->maxLength(12)->helperText('Uppercase, e.g. SAAS')->disabled($readOnly),
                                        TextInput::make('billing.billing_contact_email')->email()->required()->disabled($readOnly),
                                        TextInput::make('billing.invoice_due_days')->numeric()->minValue(0)->maxValue(90)->required()->disabled($readOnly),
                                        TextInput::make('billing.default_trial_days')->numeric()->minValue(0)->maxValue(365)->required()->disabled($readOnly),
                                        TextInput::make('billing.payment_grace_days')->numeric()->minValue(0)->maxValue(30)->required()->disabled($readOnly),
                                    ])->columns(2),
                            ]),
                        Tab::make('AI')
                            ->icon('heroicon-o-sparkles')
                            ->schema([
                                Section::make('AI provider preferences')
                                    ->description('Configuration only. API credentials remain in server environment settings; models and budgets will be enforced when the AI worker is implemented.')
                                    ->schema([
                                        Select::make('ai.text_provider')->options(['disabled'=>'Disabled','openai'=>'OpenAI'])->required()->native(false)->disabled($readOnly),
                                        Select::make('ai.image_provider')->options(['disabled'=>'Disabled','openai'=>'OpenAI'])->required()->native(false)->disabled($readOnly),
                                        TextInput::make('ai.preferred_text_model')->label('Preferred text model')->maxLength(120)->disabled($readOnly),
                                        TextInput::make('ai.preferred_image_model')->label('Preferred image model')->maxLength(120)->disabled($readOnly),
                                        TextInput::make('ai.daily_text_budget_usd_minor')->label('Text daily budget (US cents)')->numeric()->minValue(0)->required()->disabled($readOnly),
                                        TextInput::make('ai.daily_image_budget_usd_minor')->label('Image daily budget (US cents)')->numeric()->minValue(0)->required()->disabled($readOnly),
                                        TextInput::make('ai.generation_retry_limit')->numeric()->minValue(0)->maxValue(5)->required()->disabled($readOnly),
                                    ])->columns(2),
                            ]),
                        Tab::make('Social')
                            ->icon('heroicon-o-paper-airplane')
                            ->schema([
                                Section::make('Publishing defaults')
                                    ->description('Prepared for the future social integrations and scheduler; enabling a network here does not connect it.')
                                    ->schema([
                                        Select::make('social.supported_platforms')->label('Planned supported networks')
                                            ->multiple()->options(array_combine(SettingsCatalog::SOCIAL_PLATFORMS, array_map('ucfirst', SettingsCatalog::SOCIAL_PLATFORMS)))
                                            ->searchable()->native(false)->disabled($readOnly)->columnSpanFull(),
                                        Select::make('social.default_schedule_timezone')->label('Default scheduling timezone')
                                            ->options($timezoneOptions)->searchable()->native(false)->required()->disabled($readOnly),
                                        TextInput::make('social.max_schedule_days')->numeric()->minValue(1)->maxValue(365)->required()->disabled($readOnly),
                                        TextInput::make('social.publishing_retry_limit')->numeric()->minValue(0)->maxValue(10)->required()->disabled($readOnly),
                                        Toggle::make('social.approval_required_by_default')->label('Require approval by default (future policy)')->disabled($readOnly),
                                    ])->columns(2),
                            ]),
                        Tab::make('Notifications')
                            ->icon('heroicon-o-bell')
                            ->schema([
                                Section::make('Notification preferences')
                                    ->description('These preferences are saved now; delivery workers and scheduled notifications are implemented in later modules.')
                                    ->schema([
                                        TextInput::make('notifications.admin_alert_email')->email()->required()->disabled($readOnly)->columnSpanFull(),
                                        Toggle::make('notifications.failed_payment_alerts')->label('Failed payment alerts')->disabled($readOnly),
                                        Toggle::make('notifications.failed_publish_alerts')->label('Failed publishing alerts')->disabled($readOnly),
                                        Toggle::make('notifications.daily_summary_enabled')->label('Daily summary email')->disabled($readOnly),
                                        TextInput::make('notifications.daily_summary_hour_utc')->label('Daily summary hour (UTC, 0–23)')
                                            ->numeric()->minValue(0)->maxValue(23)->required()->disabled($readOnly),
                                    ])->columns(2),
                            ]),
                        Tab::make('Security')
                            ->icon('heroicon-o-shield-check')
                            ->schema([
                                Section::make('Staff security & audit policy')
                                    ->description('Staff invitation expiry can be connected to your existing invitation service using the included patch. Audit retention is a policy target, not an active deletion scheduler.')
                                    ->schema([
                                        TextInput::make('security.staff_invite_ttl_hours')->label('Staff invitation expiry (hours)')
                                            ->numeric()->minValue(1)->maxValue(72)->required()->disabled($readOnly),
                                        TextInput::make('security.security_contact_email')->email()->required()->disabled($readOnly),
                                        TextInput::make('security.audit_retention_days')->label('Audit retention target (days)')
                                            ->numeric()->minValue(30)->maxValue(3650)->required()->disabled($readOnly),
                                    ])->columns(2),
                            ]),
                    ])
                    ->persistTabInQueryString()
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function auditHistory(): Collection
    {
        abort_unless(static::canAccess(), 403);

        return PlatformSettingAudit::query()
            ->with('actor:id,name')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public function save(): void
    {
        Gate::authorize(PlatformPermission::ManageSettings->ability());
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $updated = app(PlatformSettingsService::class)->updateAll($this->form->getState(), $actor);
        $this->form->fill($updated);

        Notification::make()->title('Business settings saved')->success()->send();
    }
}
