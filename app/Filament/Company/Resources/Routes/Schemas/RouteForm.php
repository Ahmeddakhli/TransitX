<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Routes\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class RouteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('name_ar')
                    ->maxLength(255),
                Select::make('origin_station_id')
                    ->relationship('originStation', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('destination_station_id')
                    ->relationship('destinationStation', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('distance_km')
                    ->numeric()
                    ->minValue(0),
                TextInput::make('estimated_duration_minutes')
                    ->numeric()
                    ->minValue(0),
                TextInput::make('round_trip_discount_percent')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->maxValue(100),
                Toggle::make('is_active')
                    ->default(true),

                // Ordered stop repeater with cumulative fares
                Repeater::make('routeStops')
                    ->relationship('routeStops')
                    ->orderColumn('sequence_order')
                    ->schema([
                        Select::make('station_id')
                            ->relationship('station', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('time_offset_minutes')
                            ->numeric()
                            ->required()
                            ->minValue(0),
                        TextInput::make('fare_from_origin')
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->prefix('EGP')
                            ->helperText('Cumulative fare in piastres'),
                        TextInput::make('child_fare_from_origin')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('EGP'),
                        TextInput::make('special_fare_from_origin')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('EGP'),
                        Toggle::make('pickup_allowed')
                            ->default(true),
                        Toggle::make('dropoff_allowed')
                            ->default(true),
                    ])
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['station_id'] ?? null)
                    ->columnSpanFull(),
            ]);
    }
}
