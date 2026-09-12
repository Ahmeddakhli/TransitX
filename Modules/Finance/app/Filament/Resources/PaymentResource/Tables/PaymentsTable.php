<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\PaymentResource\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label(__('ID'))
                    ->searchable(),
                TextColumn::make('wallet_id')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('amount')
                    ->sortable(),
                TextColumn::make('gateway')
                    ->badge()
                    ->sortable(),
                TextColumn::make('gateway_reference')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([])
            ->recordActions([]);
    }
}
