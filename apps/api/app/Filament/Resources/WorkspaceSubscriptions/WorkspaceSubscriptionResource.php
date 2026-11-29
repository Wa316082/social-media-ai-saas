<?php

namespace App\Filament\Resources\WorkspaceSubscriptions;

use App\Enums\BillingInterval;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Filament\Resources\WorkspaceSubscriptions\Pages\ListWorkspaceSubscriptions;
use App\Filament\Resources\WorkspaceSubscriptions\Pages\ViewWorkspaceSubscription;
use App\Models\WorkspaceSubscription;
use App\Models\WorkspaceSubscriptionEntitlement;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class WorkspaceSubscriptionResource extends Resource
{
    protected static ?string $model = WorkspaceSubscription::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-receipt-percent';
    protected static string | UnitEnum | null $navigationGroup = 'Billing & Plans';
    protected static ?string $navigationLabel = 'Workspace Subscriptions';
    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('workspace.name')->label('Workspace')->searchable()->sortable(),
                TextColumn::make('plan.name')->label('Plan')->searchable(),
                TextColumn::make('status')->badge()->formatStateUsing(
                    fn (WorkspaceSubscriptionStatus $state): string => ucwords(str_replace('_', ' ', $state->value))
                )->color(fn (WorkspaceSubscriptionStatus $state): string => match ($state) {
                    WorkspaceSubscriptionStatus::Active => 'success',
                    WorkspaceSubscriptionStatus::Trialing => 'info',
                    WorkspaceSubscriptionStatus::PastDue => 'warning',
                    WorkspaceSubscriptionStatus::Canceled, WorkspaceSubscriptionStatus::Expired => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('currency'),
                TextColumn::make('billing_interval')->label('Billing')->formatStateUsing(
                    fn (BillingInterval $state): string => ucfirst($state->value)
                ),
                TextColumn::make('trial_ends_at')->label('Trial Ends')->dateTime()->placeholder('—'),
                TextColumn::make('current_period_ends_at')->label('Period Ends')->dateTime()->placeholder('—'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'pending' => 'Pending',
                    'trialing' => 'Trialing',
                    'active' => 'Active',
                    'past_due' => 'Past Due',
                    'canceled' => 'Canceled',
                    'expired' => 'Expired',
                ]),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Subscription Summary')
                ->schema([
                    TextEntry::make('public_id')->label('Reference')->copyable(),
                    TextEntry::make('workspace.name')->label('Workspace'),
                    TextEntry::make('plan.name')->label('Plan'),
                    TextEntry::make('planPrice.code')->label('Price Version')->copyable(),
                    TextEntry::make('status')->badge()->formatStateUsing(
                        fn (WorkspaceSubscriptionStatus $state): string => ucwords(str_replace('_', ' ', $state->value))
                    ),
                    TextEntry::make('source')->label('Source'),
                    TextEntry::make('amount_minor')->label('Agreed Price')->formatStateUsing(
                        fn (int $state, WorkspaceSubscription $record): string =>
                            $record->currency . ' ' . number_format($state / 100, 2)
                    ),
                    TextEntry::make('billing_interval')->formatStateUsing(
                        fn (BillingInterval $state): string => ucfirst($state->value)
                    ),
                    TextEntry::make('started_at')->dateTime()->placeholder('—'),
                    TextEntry::make('trial_ends_at')->dateTime()->placeholder('—'),
                    TextEntry::make('current_period_ends_at')->dateTime()->placeholder('—'),
                ])->columns(['default' => 1, 'lg' => 3]),
            Section::make('Entitlement Snapshot')
                ->description('Allowances captured when the subscription was provisioned.')
                ->schema([
                    RepeatableEntry::make('entitlements')
                        ->label('Features')
                        ->table([
                            TableColumn::make('Feature'),
                            TableColumn::make('Enabled'),
                            TableColumn::make('Limit'),
                        ])
                        ->schema([
                            TextEntry::make('feature_key')->formatStateUsing(
                                fn (PlanFeature $state): string => $state->value
                            ),
                            TextEntry::make('is_enabled')->formatStateUsing(
                                fn (bool $state): string => $state ? 'Enabled' : 'Disabled'
                            )->badge()->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                            TextEntry::make('limit_value')->formatStateUsing(
                                fn ($state, WorkspaceSubscriptionEntitlement $record): string =>
                                    !$record->is_enabled ? 'Not included' :
                                    ($state === null ? 'Unlimited' : number_format((int) $state))
                            ),
                        ]),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkspaceSubscriptions::route('/'),
            'view' => ViewWorkspaceSubscription::route('/{record}'),
        ];
    }
}
