<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\WalletResource\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WalletsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label(__('ID'))
                    ->searchable(),
                TextColumn::make('owner_type')
                    ->badge()
                    ->sortable(),
                TextColumn::make('owner_id')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('balance')
                    ->sortable(),
                TextColumn::make('reserved_balance')
                    ->sortable(),
                TextColumn::make('currency')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->recordActions([])
            ->defaultSort('created_at', 'desc');
    }
}
