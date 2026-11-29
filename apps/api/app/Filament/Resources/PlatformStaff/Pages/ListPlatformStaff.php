<?php
namespace App\Filament\Resources\PlatformStaff\Pages;

use App\Filament\Resources\PlatformStaff\PlatformStaffResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPlatformStaff extends ListRecords
{
    protected static string $resource = PlatformStaffResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Invite Staff Member')]; }
}
