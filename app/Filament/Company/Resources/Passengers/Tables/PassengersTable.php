<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Passengers\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PassengersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('user.phone')
                    ->label(__('Phone'))
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label(__('Email'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('gender')
                    ->badge()
                    ->placeholder('—'),
                TextColumn::make('bookings_count')
                    ->label(__('Tickets'))
                    ->counts('bookings')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('created_at')
                    ->label(__('Registered'))
                    ->date('Y-m-d')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('gender')
                    ->options(['male' => 'Male', 'female' => 'Female']),

                // The BUS365 dashboard counts "inactive users in the
                // marketplace"; this is the list behind that number.
                Filter::make('never_booked')
                    ->label(__('Never booked'))
                    ->query(fn (Builder $q): Builder => $q->doesntHave('bookings')),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }
}
