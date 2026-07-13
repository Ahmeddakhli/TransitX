<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Vehicles\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Fleet\Models\Vehicle;

class VehicleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('vehicle_type_id')
                    ->relationship('vehicleType', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('plate_number')
                    ->required()
                    ->maxLength(20),
                TextInput::make('make')
                    ->maxLength(100),
                TextInput::make('model')
                    ->maxLength(100),
                TextInput::make('year')
                    ->numeric()
                    ->minValue(1900)
                    ->maxValue(2100),
                Select::make('status')
                    ->options([
                        Vehicle::STATUS_ACTIVE => 'Active',
                        Vehicle::STATUS_MAINTENANCE => 'Maintenance',
                        Vehicle::STATUS_INACTIVE => 'Inactive',
                    ])
                    ->required(),
                DatePicker::make('insurance_expiry'),
                DatePicker::make('inspection_expiry'),
                DatePicker::make('registration_expiry'),
                Select::make('seat_layout_id')
                    ->relationship('seatLayout', 'name')
                    ->searchable()
                    ->preload(),
            ]);
    }
}
