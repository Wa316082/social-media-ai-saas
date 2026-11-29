<?php

namespace App\Filament\Resources\Plans\Pages;


use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Enums\PlanPriceStatus;
use App\Enums\PlanStatus;
use App\Enums\PlatformPermission;
use App\Filament\Resources\Plans\Actions\ManagePlanFeaturesAction;
use App\Filament\Resources\Plans\PlanResource;
use App\Models\PlanPrice;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use App\Filament\Resources\Plans\Actions\PlanLifecycleActions;

class ViewPlan extends ViewRecord
{
    protected static string $resource = PlanResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name . ' - Plan Management';
    }

    public function getSubheading(): ?string
    {
        return 'Manage subscription pricing and review historical price versions.';
    }

    protected function getHeaderActions(): array
    {
        return [
            PlanLifecycleActions::publish($this->getRecord()),
            PlanLifecycleActions::hide($this->getRecord()),
            PlanLifecycleActions::archive($this->getRecord()),
            ManagePlanFeaturesAction::make($this->getRecord()),
            Action::make('addPrice')->label('Add Price')->icon('heroicon-o-plus')->color('primary')
                ->visible(
                    fn (): bool =>
                        $this->getRecord()->status !== PlanStatus::Archived
                )
                ->modalHeading('Add Subscription Price')
                ->modalDescription(
                    'Create a draft price or activate a new selling price.'
                )
                ->modalSubmitActionLabel('Save Price')
                ->schema([
                    Select::make('currency')->label('Currency')
                        ->options(fn (): array => array_combine(
                            config('saas_billing.supported_currencies'),
                            config('saas_billing.supported_currencies')
                        ))
                        ->default('USD')->required()->native(false),

                    Select::make('billing_interval')
                        ->label('Billing Interval')
                        ->options([
                            'monthly' => 'Monthly',
                            'yearly' => 'Yearly',
                        ])
                        ->default('monthly')->required()->native(false),

                    TextInput::make('amount')
                        ->label('Price Amount')
                        ->placeholder('49.00')
                        ->helperText(
                            'Enter the amount in the selected currency. Use 0 for a free plan.'
                        )
                        ->required()
                        ->regex('/^\d{1,8}(\.\d{1,2})?$/'),

                    Select::make('availability')
                        ->label('Price Activation')
                        ->options([
                            'draft' => 'Save as Draft',
                            'active' => 'Activate New Price',
                        ])
                        ->default('active')
                        ->required()
                        ->native(false)
                        ->helperText(
                            'Activation archives the previous active price for the same currency and interval.'
                        ),
                ])
                ->action(function (array $data): void {
                    Gate::authorize(
                        PlatformPermission::ManagePlans->ability()
                    );

                    $dto = CreatePlanPriceData::fromArray([
                        'currency' => $data['currency'],
                        'billing_interval' => $data['billing_interval'],
                        'amount_minor' => self::toMinorUnits(
                            (string) $data['amount']
                        ),
                    ]);

                    $service = app(PlanPriceCatalogService::class);

                    if ($data['availability'] === 'draft') {
                        $service->createDraft(
                            $this->getRecord(),
                            $dto
                        );
                    } else {
                        $service->replaceActive(
                            $this->getRecord(),
                            $dto
                        );
                    }

                    $this->getRecord()->refresh();
                    $this->getRecord()->unsetRelation('prices');

                    Notification::make()
                        ->title('Subscription price saved')
                        ->success()
                        ->send();
                }),

            Action::make('activateDraft')
                ->label('Activate Draft Price')
                ->icon('heroicon-o-check-circle')
                ->color('gray')
                ->visible(
                    fn (): bool =>
                        $this->getRecord()->status !== PlanStatus::Archived
                        && $this->getRecord()->prices()
                            ->where(
                                'status',
                                PlanPriceStatus::Draft->value
                            )
                            ->exists()
                )
                ->modalHeading('Activate Existing Draft Price')
                ->modalDescription(
                    'The previous active price for the same currency and billing interval will be archived.'
                )
                ->modalSubmitActionLabel('Activate Price')
                ->schema([
                    Select::make('price_id')
                        ->label('Draft Price')
                        ->options(fn (): array =>
                        $this->getRecord()
                            ->prices()
                            ->where(
                                'status',
                                PlanPriceStatus::Draft->value
                            )
                            ->orderByDesc('id')
                            ->get()
                            ->mapWithKeys(
                                fn (PlanPrice $price): array => [
                                    $price->id => sprintf(
                                        '%s %s / %s (#%d)',
                                        $price->currency,
                                        number_format(
                                            $price->amount_minor / 100,
                                            2
                                        ),
                                        ucfirst(
                                            $price->billing_interval->value
                                        ),
                                        $price->id
                                    ),
                                ]
                            )
                            ->all()
                        )
                        ->searchable()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    Gate::authorize(
                        PlatformPermission::ManagePlans->ability()
                    );

                    $price = $this->getRecord()
                        ->prices()
                        ->whereKey((int) $data['price_id'])
                        ->where(
                            'status',
                            PlanPriceStatus::Draft->value
                        )
                        ->firstOrFail();

                    app(PlanPriceCatalogService::class)
                        ->activate(
                            $this->getRecord(),
                            $price
                        );

                    $this->getRecord()->refresh();
                    $this->getRecord()->unsetRelation('prices');

                    Notification::make()
                        ->title('Draft price activated')
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * Convert a human-readable amount to minor units.
     * Supports the configured two-decimal currencies.
     * Never uses floating-point arithmetic.
     */
    private static function toMinorUnits(string $amount): int
    {
        $amount = trim($amount);

        if (!preg_match(
            '/^\d{1,8}(?:\.\d{1,2})?$/D',
            $amount
        )) {
            throw ValidationException::withMessages([
                'amount' => 'Enter a valid price, such as 49.00.',
            ]);
        }

        $parts = explode('.', $amount, 2);

        $whole = (int) $parts[0];
        $fraction = str_pad($parts[1] ?? '', 2, '0');

        return ($whole * 100) + (int) $fraction;
    }
}
