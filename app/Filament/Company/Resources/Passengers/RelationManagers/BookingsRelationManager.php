<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Passengers\RelationManagers;

use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Booking\Models\Booking;

/**
 * The BUS365 "passenger booking history" panel.
 */
class BookingsRelationManager extends RelationManager
{
    protected static string $relationship = 'bookings';

    public static function getTitle(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): string
    {
        return __('Booking history');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('reference_number')
            ->modifyQueryUsing(fn ($query) => $query->with([
                'trip:id,reference_number,route_id,departure_date',
                'trip.route:id,name',
                'seat:id,label',
            ]))
            ->columns([
                TextColumn::make('reference_number')->label(__('Reference'))->searchable(),
                TextColumn::make('trip.route.name')->label(__('Route'))->placeholder('—'),
                TextColumn::make('trip.departure_date')->label(__('Departure'))->date('Y-m-d')->placeholder('—'),
                TextColumn::make('seat.label')->label(__('Seat'))->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('total_amount')
                    ->label(__('Total'))
                    ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format())
                    ->alignEnd(),
                TextColumn::make('created_at')->label(__('Booked'))->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
