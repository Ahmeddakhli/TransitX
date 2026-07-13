<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Drivers\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Fleet\Models\Driver;

class DriverForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('phone')
                    ->tel()
                    ->required()
                    ->maxLength(20),
                TextInput::make('license_number')
                    ->required()
                    ->maxLength(50),
                DatePicker::make('license_expiry')
                    ->required(),
                Textarea::make('national_id'),
                Select::make('status')
                    ->options([
                        Driver::STATUS_ACTIVE => 'Active',
                        Driver::STATUS_INACTIVE => 'Inactive',
                    ])
                    ->required(),
            ]);
    }
}
