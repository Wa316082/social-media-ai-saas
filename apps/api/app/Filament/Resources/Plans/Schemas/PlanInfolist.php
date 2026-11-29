<?php

namespace App\Filament\Resources\Plans\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class PlanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('public_id'),
                TextEntry::make('code'),
                TextEntry::make('name'),
                TextEntry::make('description')->placeholder('-')->columnSpanFull(),
                TextEntry::make('trial_days')->numeric(),
                TextEntry::make('status')->badge(),
                IconEntry::make('is_public')->boolean(),
                TextEntry::make('sort_order')->numeric(),
                TextEntry::make('created_at')->dateTime()->placeholder('-'),
                TextEntry::make('updated_at')->dateTime()->placeholder('-'),
            ]);
    }
}
