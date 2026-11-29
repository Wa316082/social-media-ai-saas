<?php

namespace App\Filament\Resources\Plans\Schemas;

use App\Enums\PlanStatus;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('public_id')->required(),
                TextInput::make('code')->required(),
                TextInput::make('name')->required(),
                Textarea::make('description')->columnSpanFull(),
                TextInput::make('trial_days')->required()->numeric()->default(0),
                Select::make('status')->options(PlanStatus::class)->default('draft')->required(),
                Toggle::make('is_public')->required(),
                TextInput::make('sort_order')->required()->numeric()->default(0),
            ]);
    }
}
