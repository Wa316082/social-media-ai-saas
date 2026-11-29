<?php
namespace App\Filament\Resources\PlatformStaff\Pages;

use App\Domain\Administration\Data\StaffAccountData;
use App\Domain\Administration\Services\PlatformStaffManagementService;
use App\Enums\PlatformRole;
use App\Filament\Resources\PlatformStaff\PlatformStaffResource;
use App\Filament\Resources\PlatformStaff\Support\StaffPermissionCatalog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPlatformStaff extends EditRecord
{
    protected static string $resource = PlatformStaffResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $staff = $this->getRecord();
        $data['name'] = $staff->user->name;
        $data['email'] = $staff->user->email;
        $data['permissions'] = $staff->permissions ?? StaffPermissionCatalog::preset($staff->role->value);
        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Disabled 'email' field is not persisted; editing identity email requires a separate verified flow.
        unset($data['email']);
        return app(PlatformStaffManagementService::class)->update(
            $record,
            StaffAccountData::fromArray($data, creating: false),
            auth()->user(),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resendInvitation')
                ->label('Resend Invitation')
                ->icon('heroicon-o-envelope')
                ->visible(fn (): bool =>
                    $this->getRecord()->role !== PlatformRole::SuperAdmin &&
                    $this->getRecord()->user->email_verified_at === null)
                ->requiresConfirmation()
                ->action(function (): void {
                    app(PlatformStaffManagementService::class)->resendInvitation(
                        $this->getRecord(), auth()->user()
                    );
                    Notification::make()->success()->title('Invitation resent')->send();
                }),
        ];
    }
}
