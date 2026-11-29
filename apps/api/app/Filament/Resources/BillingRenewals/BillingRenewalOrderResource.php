<?php

namespace App\Filament\Resources\BillingRenewals;

use App\Filament\Resources\BillingRenewals\Pages\ListBillingRenewals;
use App\Filament\Resources\BillingRenewals\Pages\ViewBillingRenewal;
use App\Models\BillingRenewalOrder;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

final class BillingRenewalOrderResource extends Resource
{
    protected static ?string $model = BillingRenewalOrder::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-path';
    protected static string | UnitEnum | null $navigationGroup = 'Billing & Plans';
    protected static ?string $navigationLabel = 'Renewal Payments';
    protected static ?int $navigationSort = 5;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('payment.tran_id')->label('Transaction')->copyable()->searchable(),
            TextColumn::make('workspace.name')->label('Workspace')->searchable(),
            TextColumn::make('subscription.public_id')->label('Subscription')->copyable()->limit(13),
            TextColumn::make('payment.amount_minor')->label('Amount')->formatStateUsing(
                fn (int $state, BillingRenewalOrder $record): string =>
                    $record->payment->currency . ' ' . number_format($state / 100, 2)
            ),
            TextColumn::make('status')->badge()->color(
                fn (string $state): string => match ($state) {
                    'paid' => 'success', 'held' => 'danger', 'pending' => 'warning', default => 'gray',
                }
            ),
            TextColumn::make('period_ends_at')->label('Renewed Through')->dateTime()->placeholder('—'),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])->filters([
            SelectFilter::make('status')->options([
                'pending' => 'Pending', 'paid' => 'Paid', 'held' => 'Held', 'failed' => 'Failed',
            ]),
        ])->recordActions([ViewAction::make()])->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Renewal Payment')
                ->description('Read-only hosted checkout and verification status. Held payments require review.')
                ->schema([
                    TextEntry::make('status')->badge(),
                    TextEntry::make('workspace.name')->label('Workspace'),
                    TextEntry::make('subscription.public_id')->label('Subscription')->copyable(),
                    TextEntry::make('payment.tran_id')->label('Gateway Transaction')->copyable(),
                    TextEntry::make('payment.status')->label('Gateway Verification'),
                    TextEntry::make('expected_period_ends_at')->label('Original Expiry')->dateTime(),
                    TextEntry::make('period_starts_at')->label('Renewal Starts')->dateTime()->placeholder('—'),
                    TextEntry::make('period_ends_at')->label('Renewal Ends')->dateTime()->placeholder('—'),
                ])->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBillingRenewals::route('/'),
            'view' => ViewBillingRenewal::route('/{record}'),
        ];
    }
}
