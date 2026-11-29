<?php

namespace App\Filament\Resources\BillingRenewals\Pages;

use App\Filament\Resources\BillingRenewals\BillingRenewalOrderResource;
use Filament\Resources\Pages\ListRecords;

final class ListBillingRenewals extends ListRecords
{
    protected static string $resource = BillingRenewalOrderResource::class;
}
