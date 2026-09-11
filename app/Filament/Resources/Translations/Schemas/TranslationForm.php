<?php

declare(strict_types=1);

namespace App\Filament\Resources\Translations\Schemas;

use App\Models\Language;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TranslationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('language_id')
                    ->label(__('Language'))
                    ->options(fn () => Language::where('is_active', true)->pluck('name', 'id'))
                    ->required()
                    ->searchable(),

                TextInput::make('group')
                    ->label(__('Group'))
                    ->required()
                    ->maxLength(100)
                    ->helperText(__('e.g. website, notifications, validation, auth'))
                    ->placeholder('website'),

                TextInput::make('key')
                    ->label(__('Key'))
                    ->required()
                    ->maxLength(255)
                    ->helperText(__('The translation key (e.g. "Book a Trip", "meta_home_title")')),

                Textarea::make('value')
                    ->label(__('Value'))
                    ->rows(3)
                    ->helperText(__('The translated text. Use :param for parameters like :name.')),

                // Read-only metadata
                TextInput::make('created_at')
                    ->label(__('Created'))
                    ->disabled()
                    ->visibleOn('edit'),

                TextInput::make('updated_at')
                    ->label(__('Last Updated'))
                    ->disabled()
                    ->visibleOn('edit'),
            ]);
    }
}
