<?php

namespace App\Filament\Resources\SocialAccounts;

use App\Filament\Resources\SocialAccounts\Pages\ListSocialAccounts;
use App\Filament\Resources\SocialAccounts\Pages\ViewSocialAccount;
use App\Models\SocialAccount;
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

/**
 * Read-only admin view of connected social accounts (Module 9).
 * Staff can audit connections and see why one failed, but tokens are
 * never shown anywhere — not in the table, not in the view page.
 */
class SocialAccountResource extends Resource
{
    protected static ?string $model = SocialAccount::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-share';
    protected static string | UnitEnum | null $navigationGroup = 'Social & Content';
    protected static ?string $navigationLabel = 'Social Accounts';
    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('workspace.name')->label('Workspace')->searchable()->sortable(),
                TextColumn::make('provider')->badge()->color(
                    fn (string $state): string => match ($state) {
                        'facebook' => 'info',
                        'instagram' => 'danger',
                        'linkedin' => 'info',
                        'x' => 'gray',
                        'pinterest' => 'danger',
                        'tiktok' => 'gray',
                        'youtube' => 'danger',
                        default => 'warning',
                    }
                ),
                TextColumn::make('name')->label('Account')->searchable()
                    ->description(fn (SocialAccount $record): ?string => $record->username),
                TextColumn::make('provider_account_id')->label('Provider ID')->copyable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->badge()->color(
                    fn (string $state): string => match ($state) {
                        'connected' => 'success',
                        'expired' => 'warning',
                        'error' => 'danger',
                        'disconnected' => 'gray',
                        default => 'gray',
                    }
                ),
                TextColumn::make('expires_at')->label('Token Expires')->dateTime()->sortable()->placeholder('Never'),
                // Dev-only test accounts (Module 9): no real provider behind them.
                TextColumn::make('is_test')->label('Test')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'TEST' : 'REAL')
                    ->color(fn ($state): string => $state ? 'warning' : 'gray'),
                TextColumn::make('created_at')->label('Connected At')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('provider')->options([
                    'facebook' => 'Facebook',
                    'instagram' => 'Instagram',
                    'linkedin' => 'LinkedIn',
                    'x' => 'X',
                    'pinterest' => 'Pinterest',
                    'tiktok' => 'TikTok',
                    'youtube' => 'YouTube',
                    'test' => 'Test Network',
                ]),
                SelectFilter::make('status')->options([
                    'connected' => 'Connected',
                    'expired' => 'Expired',
                    'error' => 'Error',
                    'disconnected' => 'Disconnected',
                ]),
                SelectFilter::make('is_test')->label('Test account')->options([
                    1 => 'Test accounts',
                    0 => 'Real accounts',
                ]),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Social Account')
                ->description('Read-only connection audit. Tokens are never displayed.')
                ->schema([
                    TextEntry::make('workspace.name')->label('Workspace'),
                    TextEntry::make('provider')->badge(),
                    TextEntry::make('name')->label('Account Name')->placeholder('—'),
                    TextEntry::make('username')->label('Handle')->placeholder('—'),
                    TextEntry::make('provider_account_id')->label('Provider Account ID')->copyable(),
                    TextEntry::make('avatar_url')->label('Avatar URL')->placeholder('—')->copyable(),
                    TextEntry::make('status')->badge()->color(
                        fn (string $state): string => match ($state) {
                            'connected' => 'success',
                            'expired' => 'warning',
                            'error' => 'danger',
                            'disconnected' => 'gray',
                            default => 'gray',
                        }
                    ),
                    TextEntry::make('scopes')->label('Granted Scopes')
                        ->formatStateUsing(fn ($state): string => is_array($state) && $state !== []
                            ? implode(', ', $state)
                            : '—'),
                    TextEntry::make('expires_at')->label('Token Expires')->dateTime()->placeholder('Never'),
                    TextEntry::make('last_refreshed_at')->label('Last Refreshed')->dateTime()->placeholder('—'),
                    TextEntry::make('last_error')->label('Last Error')->placeholder('—'),
                    TextEntry::make('is_test')->label('Test account')
                        ->badge()
                        ->formatStateUsing(fn ($state): string => $state ? 'TEST — no real provider' : 'Real provider account')
                        ->color(fn ($state): string => $state ? 'warning' : 'gray'),
                    TextEntry::make('connected_by.name')->label('Connected By')->placeholder('—'),
                    TextEntry::make('created_at')->label('Connected At')->dateTime(),
                    TextEntry::make('metadata')->label('Provider Metadata')
                        ->formatStateUsing(fn ($state): string => $state !== null
                            ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                            : '—'),
                ])->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSocialAccounts::route('/'),
            'view' => ViewSocialAccount::route('/{record}'),
        ];
    }
}
