<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Stations\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Modules\Geography\Models\Station;

class StationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('city_id')
                    ->relationship('city', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('name_ar')
                    ->maxLength(255),
                TextInput::make('code')
                    ->required()
                    ->maxLength(20)
                    ->unique(Station::class, ignoreRecord: true),
                Select::make('type')
                    ->options([
                        Station::TYPE_TERMINAL => 'Terminal',
                        Station::TYPE_HUB => 'Hub',
                        Station::TYPE_ROADSIDE_STOP => 'Roadside Stop',
                    ])
                    ->required(),
                Textarea::make('address')
                    ->columnSpanFull(),
                TextInput::make('latitude')
                    ->numeric()
                    ->step(0.0000001),
                TextInput::make('longitude')
                    ->numeric()
                    ->step(0.0000001),
                Toggle::make('is_active')
                    ->default(true),
                TextInput::make('sort_order')
                    ->numeric()
                    ->default(0),
            ]);
    }
}
