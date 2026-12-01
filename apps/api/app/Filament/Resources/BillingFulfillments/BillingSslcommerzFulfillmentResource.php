<?php

namespace App\Filament\Resources\BillingFulfillments;

use App\Filament\Resources\BillingFulfillments\Pages\ListBillingFulfillments;
use App\Filament\Resources\BillingFulfillments\Pages\ViewBillingFulfillment;
use App\Models\BillingSslcommerzFulfillment;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BillingSslcommerzFulfillmentResource extends Resource
{
    protected static ?string $model = BillingSslcommerzFulfillment::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-shield-check';
    protected static string | UnitEnum | null $navigationGroup = 'Billing & Plans';
    protected static ?string $navigationLabel = 'Payment Fulfillments';
    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('payment.tran_id')->label('Transaction')->searchable()->copyable(),
                TextColumn::make('workspace.name')->label('Workspace')->searchable(),
                TextColumn::make('payment.currency')->label('Currency'),
                TextColumn::make('payment.amount_minor')->label('Amount')->formatStateUsing(
                    fn ($state, BillingSslcommerzFulfillment $record): string =>
                        $record->payment->currency . ' ' . number_format((int) $state / 100, 2)
                ),
                TextColumn::make('status')->badge()->color(
                    fn (string $state): string => $state === 'applied' ? 'success' : 'warning'
                ),
                // Dev-only test payments (Module 8): no real money moved.
                TextColumn::make('payment.is_test')->label('Test')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'TEST' : 'REAL')
                    ->color(fn ($state): string => $state ? 'warning' : 'gray'),
                TextColumn::make('reason')->label('Hold Reason')->placeholder('—'),
                TextColumn::make('created_at')->label('Processed')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'applied' => 'Applied', 'held' => 'Held for review',
                ]),
                SelectFilter::make('is_test')->label('Test payment')->options([
                    1 => 'Test payments', 0 => 'Real payments',
                ])->query(function (Builder $query, array $data): Builder {
                    if (!isset($data['value']) || $data['value'] === '' || $data['value'] === null) {
                        return $query;
                    }

                    return $query->whereHas('payment', fn (Builder $q): Builder =>
                        $q->where('is_test', (bool) $data['value']));
                }),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Verified Payment Fulfillment')
                ->description('Read-only payment-to-subscription audit and exceptions.')
                ->schema([
                    TextEntry::make('payment.tran_id')->label('SSLCOMMERZ Transaction')->copyable(),
                    TextEntry::make('payment.validation_id')->label('Validation ID')->copyable(),
                    TextEntry::make('payment.is_test')->label('Test payment')
                        ->badge()
                        ->formatStateUsing(fn ($state): string => $state ? 'TEST — no real money' : 'Real gateway payment')
                        ->color(fn ($state): string => $state ? 'warning' : 'gray'),
                    TextEntry::make('workspace.name')->label('Workspace'),
                    TextEntry::make('payment.status')->label('Payment Verification'),
                    TextEntry::make('status')->badge()->color(
                        fn (string $state): string => $state === 'applied' ? 'success' : 'warning'
                    ),
                    TextEntry::make('reason')->label('Hold Reason')->placeholder('—'),
                    TextEntry::make('subscription.public_id')->label('Subscription Reference')->copyable()->placeholder('Not provisioned'),
                    TextEntry::make('created_at')->label('Processed At')->dateTime(),
                ])->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBillingFulfillments::route('/'),
            'view' => ViewBillingFulfillment::route('/{record}'),
        ];
    }
}
