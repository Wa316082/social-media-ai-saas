<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Filament\Resources\Plans\PlanResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;

class CreatePlan extends CreateRecord
{
    protected static string $resource = PlanResource::class;

    // Cleaner interface: one primary creation action.
    protected static bool $canCreateAnother = false;

    // Prevent the form from becoming too wide.
    public function getMaxContentWidth(): Width
    {
        return Width::FiveExtraLarge;
    }

    public function getTitle(): string
    {
        return 'Create Subscription Plan';
    }

    public function getSubheading(): ?string
    {
        return 'Set up a new plan. Pricing and feature limits can be configured after creation.';
    }

    // Keep the existing validated business service.
    protected function handleRecordCreation(array $data): Model
    {
        return app(PlanCatalogService::class)
            ->createDraft(
                CreatePlanData::fromArray($data)
            );
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Subscription plan draft created successfully';
    }
}
