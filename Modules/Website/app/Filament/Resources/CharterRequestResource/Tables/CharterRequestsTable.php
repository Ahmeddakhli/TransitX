<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\CharterRequestResource\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Website\Models\CharterRequest;

class CharterRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->searchable(),
                TextColumn::make('passenger_count')
                    ->label(__('Pax'))
                    ->sortable(),
                TextColumn::make('originStation.name')
                    ->label(__('From'))
                    ->placeholder('—'),
                TextColumn::make('destinationStation.name')
                    ->label(__('To'))
                    ->placeholder('—'),
                TextColumn::make('travel_date')
                    ->date()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        CharterRequest::STATUS_CONFIRMED => 'success',
                        CharterRequest::STATUS_CANCELLED => 'danger',
                        CharterRequest::STATUS_QUOTED, CharterRequest::STATUS_CONTACTED => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        CharterRequest::STATUS_PENDING => 'Pending',
                        CharterRequest::STATUS_CONTACTED => 'Contacted',
                        CharterRequest::STATUS_QUOTED => 'Quoted',
                        CharterRequest::STATUS_CONFIRMED => 'Confirmed',
                        CharterRequest::STATUS_CANCELLED => 'Cancelled',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
