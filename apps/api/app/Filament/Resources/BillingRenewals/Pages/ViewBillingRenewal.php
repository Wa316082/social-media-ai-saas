<?php

namespace App\Filament\Resources\BillingRenewals\Pages;

use App\Filament\Resources\BillingRenewals\BillingRenewalOrderResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewBillingRenewal extends ViewRecord
{
    protected static string $resource = BillingRenewalOrderResource::class;
}
