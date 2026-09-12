<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Trips\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Read-only passenger manifest for a trip. This is the only route by which a
 * driver reaches passenger data in the panel — the trip query is already
 * narrowed to their own trips, so the manifest inherits that scope.
 */
class PassengersRelationManager extends RelationManager
{
    protected static string $relationship = 'bookings';

    protected static ?string $title = 'Passengers';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('reference_number')
            ->defaultSort('seat.seat_number')
            ->columns([
                TextColumn::make('reference_number')
                    ->label(__('Reference'))
                    ->searchable(),
                TextColumn::make('seat.seat_number')
                    ->label(__('Seat'))
                    ->sortable(),
                TextColumn::make('passenger.user.name')
                    ->label(__('Passenger'))
                    ->searchable(),
                TextColumn::make('passenger.user.phone')
                    ->label(__('Phone')),
                TextColumn::make('status')
                    ->badge(),
            ])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
