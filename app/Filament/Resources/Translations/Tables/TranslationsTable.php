<?php

declare(strict_types=1);

namespace App\Filament\Resources\Translations\Tables;

use App\Models\Language;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TranslationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('language.name')
                    ->label(__('Language'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('group')
                    ->label(__('Group'))
                    ->badge()
                    ->searchable()
                    ->sortable(),

                TextColumn::make('key')
                    ->label(__('Key'))
                    ->searchable()
                    ->sortable()
                    ->limit(60),

                TextColumn::make('value')
                    ->label(__('Value'))
                    ->searchable()
                    ->limit(80)
                    ->html()
                    ->formatStateUsing(fn (?string $state) => nl2br(e($state ?? ''))),

                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('language_id')
                    ->label(__('Language'))
                    ->options(fn () => Language::where('is_active', true)->pluck('name', 'id'))
                    ->searchable(),

                SelectFilter::make('group')
                    ->label(__('Group'))
                    ->options(fn () => \App\Models\Translation::distinct()->pluck('group', 'group')->toArray())
                    ->searchable(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('updated_at', 'desc');
    }
}
