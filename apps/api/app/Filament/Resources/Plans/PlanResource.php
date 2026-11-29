<?php

namespace App\Filament\Resources\Plans;

use App\Filament\Resources\Plans\Pages\CreatePlan;
use App\Filament\Resources\Plans\Pages\ListPlans;
use App\Filament\Resources\Plans\Pages\ViewPlan;
use App\Models\Plan;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;
use App\Enums\BillingInterval;
use App\Enums\PlanPriceStatus;
use App\Models\PlanPrice;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Actions\ViewAction;
use App\Enums\PlanFeature;
use App\Filament\Resources\Plans\Support\PlanFeatureForm;
use App\Models\PlanEntitlement;


class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string | BackedEnum | null $navigationIcon =
        'heroicon-o-credit-card';

    protected static string | UnitEnum | null $navigationGroup =
        'Billing & Plans';

    protected static ?string $navigationLabel =
        'Subscription Plans';

    protected static ?int $navigationSort = 1;


    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 3,])
                ->schema([
                    // LEFT: PLAN INFORMATION
                    Section::make('Plan Information')
                        ->description(
                            'Enter the basic information for this subscription plan.'
                        )
                        ->icon('heroicon-o-clipboard-document-list')
                        ->schema([
                            TextInput::make('name')
                                ->label('Plan Name')
                                ->placeholder('e.g. Professional')
                                ->prefixIcon('heroicon-o-tag')
                                ->required()
                                ->maxLength(160)
                                ->live(onBlur: true)
                                ->afterStateUpdated(
                                    function (Get $get, Set $set, ?string $old, ?string $state): void {
                                        $previousCode = Str::slug($old ?? '', '_');
                                        // Don't overwrite a code the
                                        // administrator changed manually.
                                        if (($get('code') ?? '') === $previousCode) {
                                            $set('code', Str::slug($state ?? '', '_'));
                                        }
                                    }
                                )
                                ->helperText('A clear name that customers will recognize.'),

                            TextInput::make('code')
                                ->label('Plan Code')
                                ->placeholder('e.g. professional')
                                ->prefixIcon('heroicon-o-hashtag')
                                ->required()
                                ->maxLength(80)
                                ->regex('/^[a-z][a-z0-9_]*$/')
                                ->unique(table: 'plans', column: 'code')
                                ->helperText('Automatically generated from the name. Must be unique.'),

                            Textarea::make('description')
                                ->label('Plan Description')
                                ->placeholder('Describe the target customers and benefits of this plan...')
                                ->rows(5)
                                ->maxLength(2000)
                                ->helperText('This description can later appear on your pricing page.'),
                        ])
                        ->columns(1)
                        ->columnSpan([
                            'default' => 1,
                            'xl' => 2,
                        ]),

                    // RIGHT: PLAN SETTINGS
                    Section::make('Plan Settings')
                        ->description(
                            'Control the trial period and display order.'
                        )
                        ->icon('heroicon-o-adjustments-horizontal')
                        ->schema([
                            TextInput::make('trial_days')
                                ->label('Free Trial Days')
                                ->prefixIcon('heroicon-o-calendar-days')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(365)
                                ->default(0)
                                ->required()
                                ->helperText('Use 0 to disable the free trial.'),

                            TextInput::make('sort_order')
                                ->label('Display Order')
                                ->prefixIcon('heroicon-o-bars-3')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(1000000)
                                ->default(0)
                                ->required()
                                ->helperText('Lower numbers appear first in the plan list.'),
                        ])
                        ->columns(1)
                        ->columnSpan(['default' => 1, 'xl' => 1]),
                ])->columnSpanFull(),
        ]);
    }


    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('code')->searchable()->copyable(),
                TextColumn::make('status')->badge(),
                IconColumn::make('is_public')->label('Public')->boolean(),
                TextColumn::make('trial_days')->label('Trial Days')->sortable(),
                TextColumn::make('created_at')->label('Created')->dateTime()->sortable(),
            ])

            ->recordActions([
                ViewAction::make()->label('Manage Plan'),
            ])
            ->recordUrl(
                fn (Plan $record): string =>
                self::getUrl('view', [
                    'record' => $record,
                ])
            )

            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'active' => 'Active',
                        'archived' => 'Archived',
                    ]),
            ])
            ->defaultSort('created_at', 'desc');
    }



    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plan Overview')
                ->description('General details and current publication status.')
                ->icon('heroicon-o-clipboard-document-list')
                ->schema([
                    TextEntry::make('name')->label('Plan Name')->weight('bold'),
                    TextEntry::make('code')->label('Plan Code')->copyable(),
                    TextEntry::make('status')->badge(),
                    IconEntry::make('is_public')->label('Publicly Available')->boolean(),
                    TextEntry::make('trial_days')->label('Trial Period')->suffix(' days'),
                    TextEntry::make('description')->placeholder('No description provided.')->columnSpanFull(),
                ])->columns(3),

            Section::make('Subscription Pricing')
                ->description('Current and historical prices. Published prices retain their original amounts.')
                ->icon('heroicon-o-credit-card')
                ->schema([
                    RepeatableEntry::make('prices')
                        ->label('Price Versions')
                        ->table([
                            TableColumn::make('Price Code'),
                            TableColumn::make('Currency'),
                            TableColumn::make('Interval'),
                            TableColumn::make('Amount'),
                            TableColumn::make('Status'),
                        ])
                        ->schema([
                            TextEntry::make('code')->copyable()->limit(24),
                            TextEntry::make('currency'),

                            TextEntry::make('billing_interval')
                                ->formatStateUsing(fn ($state): string =>
                                    ucfirst($state instanceof BillingInterval ? $state->value : (string) $state)
                                ),

                            TextEntry::make('amount_minor')
                                ->label('Amount')
                                ->formatStateUsing(fn ($state, PlanPrice $record): string =>
                                    $record->currency . ' ' . number_format((int) $state / 100, 2)
                                ),

                            TextEntry::make('status')->badge()
                                ->formatStateUsing(fn ($state): string =>
                                    ucfirst($state instanceof PlanPriceStatus ? $state->value : (string) $state)
                                )
                                ->color(fn ($state): string => match (
                                    $state instanceof PlanPriceStatus ? $state->value : (string) $state) {
                                        'active' => 'success', 'archived' => 'warning', default => 'gray',
                                    }
                                ),
                        ]),
                ])->columnSpanFull(),

            Section::make('Plan Features & Limits')
                ->description('Current workspace, publishing, AI and storage allowances.')
                ->icon('heroicon-o-adjustments-horizontal')
                ->schema([
                    RepeatableEntry::make('entitlements')
                        ->label('Configured Features')
                        ->table([
                            TableColumn::make('Feature'),
                            TableColumn::make('Status'),
                            TableColumn::make('Allowance'),
                        ])
                        ->schema([
                            TextEntry::make('feature_key')
                                ->label('Feature')
                                ->formatStateUsing(
                                    fn (PlanFeature $state): string =>
                                    PlanFeatureForm::label($state)
                                ),

                            TextEntry::make('is_enabled')
                                ->label('Status')
                                ->badge()
                                ->formatStateUsing(
                                    fn (bool $state): string =>
                                    $state ? 'Enabled' : 'Disabled'
                                )
                                ->color(
                                    fn (bool $state): string =>
                                    $state ? 'success' : 'gray'
                                ),

                            TextEntry::make('allowance')
                                ->label('Allowance')
                                ->state(
                                    function (PlanEntitlement $record): string {
                                        if (! $record->is_enabled) {
                                            return 'Not available';
                                        }

                                        if ($record->feature_key->isBoolean()) {
                                            return 'Included';
                                        }

                                        if ($record->limit_value === null) {
                                            return 'Unlimited';
                                        }

                                        return number_format(
                                            $record->limit_value
                                        );
                                    }
                                ),
                        ]),
                ])->columnSpanFull(),

        ]);
    }


    public static function getPages(): array
    {
        return [
            'index' => ListPlans::route('/'),
            'create' => CreatePlan::route('/create'),
            'view' => ViewPlan::route('/{record}'),
        ];
    }
}
