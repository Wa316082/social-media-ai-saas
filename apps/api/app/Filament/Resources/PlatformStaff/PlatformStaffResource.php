<?php
namespace App\Filament\Resources\PlatformStaff;

use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Filament\Resources\PlatformStaff\Pages\CreatePlatformStaff;
use App\Filament\Resources\PlatformStaff\Pages\EditPlatformStaff;
use App\Filament\Resources\PlatformStaff\Pages\ListPlatformStaff;
use App\Filament\Resources\PlatformStaff\Support\StaffPermissionCatalog;
use App\Models\PlatformStaff;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PlatformStaffResource extends Resource
{
    protected static ?string $model = PlatformStaff::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-user-group';
    protected static string | UnitEnum | null $navigationGroup = 'Administration';
    protected static ?string $navigationLabel = 'Admin Staff';
    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Staff Account')
                ->description('Invite a new administrator. Staff get their own sign-in, separate from customer workspaces.')
                ->schema([
                    TextInput::make('name')->label('Full Name')->required()->maxLength(255),
                    TextInput::make('email')->label('Work Email')->email()->required()->maxLength(255)
                        ->disabled(fn (string $operation): bool => $operation === 'edit')
                        ->helperText('An invitation email is sent to new staff. Existing email addresses cannot be changed here.'),
                    Select::make('role')->label('Role Preset')->options([
                        PlatformRole::Custom->value => 'Custom Permissions',
                        PlatformRole::Operations->value => 'Operations (editable preset)',
                        PlatformRole::Support->value => 'Support (editable preset)',
                        PlatformRole::Finance->value => 'Finance (editable preset)',
                    ])->required()->default(PlatformRole::Custom->value)->live()
                        ->afterStateUpdated(fn (?string $state, Set $set) =>
                            $set('permissions', StaffPermissionCatalog::preset($state)))
                        ->helperText('Selecting a role fills suggested permissions. You can customize them below.'),
                    Select::make('status')->label('Access Status')->options([
                        PlatformStaffStatus::Active->value => 'Active',
                        PlatformStaffStatus::Suspended->value => 'Suspended',
                    ])->required()->default(PlatformStaffStatus::Active->value),
                ])->columns(2),
            Section::make('Module Permissions')
                ->description('Choose exactly what this staff member can view or manage. Manage permissions imply view permissions. Super Admin privileges cannot be assigned here.')
                ->schema([
                    CheckboxList::make('permissions')->label('Allowed Modules & Actions')
                        ->options(StaffPermissionCatalog::options())
                        ->default([])->columns(['default' => 1, 'lg' => 2])
                        ->searchable()->bulkToggleable()->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('user.name')->label('Name')->searchable()->sortable(),
            TextColumn::make('user.email')->label('Email')->searchable(),
            TextColumn::make('role')->badge()->formatStateUsing(fn ($state) =>
                $state instanceof PlatformRole ? ucwords(str_replace('_', ' ', $state->value)) : (string) $state),
            TextColumn::make('status')->badge()->color(fn ($state) =>
                ($state instanceof PlatformStaffStatus ? $state->value : $state) === 'active' ? 'success' : 'danger'),
            TextColumn::make('user.email_verified_at')->label('Invitation Accepted')->formatStateUsing(
                fn ($state) => $state ? 'Yes' : 'Pending'),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])
        ->filters([
            SelectFilter::make('status')->options([
                'active' => 'Active', 'suspended' => 'Suspended',
            ]),
        ])
        ->recordActions([EditAction::make()])
        ->defaultSort('created_at','desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlatformStaff::route('/'),
            'create' => CreatePlatformStaff::route('/create'),
            'edit' => EditPlatformStaff::route('/{record}/edit'),
        ];
    }
}
