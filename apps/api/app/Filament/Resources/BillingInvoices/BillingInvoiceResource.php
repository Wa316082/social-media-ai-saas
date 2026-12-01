<?php

namespace App\Filament\Resources\BillingInvoices;

use App\Filament\Resources\BillingInvoices\Pages\ListBillingInvoices;
use App\Filament\Resources\BillingInvoices\Pages\ViewBillingInvoice;
use App\Models\BillingInvoice;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

final class BillingInvoiceResource extends Resource
{
    protected static ?string $model = BillingInvoice::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static string | UnitEnum | null $navigationGroup = 'Billing & Plans';
    protected static ?string $navigationLabel = 'Payment Receipts';
    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('invoice_number')->label('Receipt')->searchable()->copyable(),
            TextColumn::make('workspace_name')->label('Workspace')->searchable(),
            TextColumn::make('plan_name')->label('Plan'),
            TextColumn::make('currency')->label('Currency'),
            TextColumn::make('amount_minor')->label('Amount')->formatStateUsing(
                fn (int $state, BillingInvoice $record): string =>
                    $record->currency . ' ' . number_format($state / 100, 2)
            ),
            // Dev-only test payments (Module 8): no real money moved.
            TextColumn::make('payment.is_test')->label('Test')
                ->badge()
                ->formatStateUsing(fn ($state): string => $state ? 'TEST' : 'REAL')
                ->color(fn ($state): string => $state ? 'warning' : 'gray'),
            TextColumn::make('paid_at')->label('Paid At')->dateTime()->sortable(),
        ])->recordActions([ViewAction::make()])->defaultSort('paid_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Verified Payment Receipt')
                ->description('Read-only record of successful payment. Not a VAT/tax invoice.')
                ->schema([
                    TextEntry::make('invoice_number')->label('Receipt Number')->copyable(),
                    TextEntry::make('merchant_name')->label('Merchant'),
                    TextEntry::make('workspace_name')->label('Workspace'),
                    TextEntry::make('buyer_email')->label('Buyer Email'),
                    TextEntry::make('plan_name')->label('Subscription Plan'),
                    TextEntry::make('currency')->label('Currency'),
                    TextEntry::make('amount_minor')->label('Amount')->formatStateUsing(
                        fn (int $state, BillingInvoice $record): string =>
                            $record->currency . ' ' . number_format($state / 100, 2)
                    ),
                    TextEntry::make('period_starts_at')->dateTime(),
                    TextEntry::make('period_ends_at')->dateTime(),
                    TextEntry::make('paid_at')->dateTime(),
                    TextEntry::make('payment.tran_id')->label('Gateway Transaction')->copyable(),
                    TextEntry::make('payment.is_test')->label('Test payment')
                        ->badge()
                        ->formatStateUsing(fn ($state): string => $state ? 'TEST — no real money' : 'Real gateway payment')
                        ->color(fn ($state): string => $state ? 'warning' : 'gray'),
                ])->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBillingInvoices::route('/'),
            'view' => ViewBillingInvoice::route('/{record}'),
        ];
    }
}
