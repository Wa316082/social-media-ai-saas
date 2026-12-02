<?php

namespace App\Filament\Resources\BusinessProfiles;

use App\Filament\Resources\BusinessProfiles\Pages\ListBusinessProfiles;
use App\Filament\Resources\BusinessProfiles\Pages\ViewBusinessProfile;
use App\Models\BusinessProfile;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Read-only admin view of business profiles (Module 11 slice 1).
 * Staff can audit the brand voice a workspace's AI writes in, but
 * profiles are never edited here — no tokens, no editing.
 */
class BusinessProfileResource extends Resource
{
    protected static ?string $model = BusinessProfile::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';
    protected static string | UnitEnum | null $navigationGroup = 'Social & Content';
    protected static ?string $navigationLabel = 'Business Profiles';
    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('workspace.name')->label('Workspace')->searchable()->sortable(),
                TextColumn::make('business_name')->label('Business')->searchable()->sortable()->placeholder('—'),
                TextColumn::make('tone')->label('Tone')->searchable()->placeholder('—'),
                TextColumn::make('target_audience')->label('Audience')->limit(60)->placeholder('—'),
                TextColumn::make('updated_at')->label('Updated')->dateTime()->sortable(),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Business profile')
                ->description('Read-only brand voice. The AI prepends this to generation prompts server-side.')
                ->schema([
                    TextEntry::make('workspace.name')->label('Workspace'),
                    TextEntry::make('business_name')->label('Business Name')->placeholder('—'),
                    TextEntry::make('description')->label('About the Business')->placeholder('—'),
                    TextEntry::make('tone')->label('Tone')->placeholder('—'),
                    TextEntry::make('target_audience')->label('Target Audience')->placeholder('—'),
                    TextEntry::make('created_at')->label('Created At')->dateTime(),
                    TextEntry::make('updated_at')->label('Updated At')->dateTime(),
                ])->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBusinessProfiles::route('/'),
            'view' => ViewBusinessProfile::route('/{record}'),
        ];
    }
}
