<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Trips\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

class TripForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('route_id')
                    ->relationship('route', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('vehicle_id')
                    ->relationship('vehicle', 'plate_number')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('driver_id')
                    ->relationship('driver', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('reference_number')
                    ->required()
                    ->maxLength(30)
                    ->unique(Trip::class, ignoreRecord: true),
                DatePicker::make('departure_date')
                    ->required(),
                DateTimePicker::make('scheduled_departure')
                    ->required(),
                DateTimePicker::make('scheduled_arrival')
                    ->required(),
                Select::make('status')
                    ->options([
                        TripStatus::Scheduled->value => TripStatus::Scheduled->label(),
                        TripStatus::Boarding->value => TripStatus::Boarding->label(),
                        TripStatus::InProgress->value => TripStatus::InProgress->label(),
                        TripStatus::Completed->value => TripStatus::Completed->label(),
                        TripStatus::Cancelled->value => TripStatus::Cancelled->label(),
                        TripStatus::Delayed->value => TripStatus::Delayed->label(),
                    ])
                    ->required(),
                TextInput::make('cancellation_reason')
                    ->columnSpanFull(),
                Select::make('trip_template_id')
                    ->relationship('tripTemplate', 'id')
                    ->searchable()
                    ->preload(),
            ]);
    }
}
