<?php
namespace App\Filament\Resources\PlatformStaff\Pages;

use App\Domain\Administration\Data\StaffAccountData;
use App\Domain\Administration\Services\PlatformStaffManagementService;
use App\Filament\Resources\PlatformStaff\PlatformStaffResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePlatformStaff extends CreateRecord
{
    protected static string $resource = PlatformStaffResource::class;
    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return app(PlatformStaffManagementService::class)->create(
            StaffAccountData::fromArray($data, creating: true),
            auth()->user(),
        );
    }
    protected function getRedirectUrl(): string { return $this->getResource()::getUrl('index'); }
    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Staff invited. They must accept the email invitation before signing in.';
    }
}
