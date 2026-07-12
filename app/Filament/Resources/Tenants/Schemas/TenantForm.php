<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenants\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Organization\Enums\TenantStatus;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('slug')
                    ->required(),
                TextInput::make('plan')
                    ->required()
                    ->default('starter'),
                Select::make('status')
                    ->options(TenantStatus::class)
                    ->default('trial')
                    ->required(),
                DatePicker::make('trial_ends_at'),
            ]);
    }
}
