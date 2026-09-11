<?php

declare(strict_types=1);

namespace App\Filament\Resources\Languages\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class LanguageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->label(__('Language Code'))
                    ->required()
                    ->maxLength(10)
                    ->unique(ignoreRecord: true)
                    ->helperText(__('e.g. en, ar, fr')),

                TextInput::make('name')
                    ->label(__('Name'))
                    ->required()
                    ->maxLength(100)
                    ->helperText(__('Language name in English')),

                TextInput::make('name_native')
                    ->label(__('Native Name'))
                    ->required()
                    ->maxLength(100)
                    ->helperText(__('Language name in its own script')),

                Select::make('direction')
                    ->label(__('Direction'))
                    ->options([
                        'ltr' => __('Left to Right (LTR)'),
                        'rtl' => __('Right to Left (RTL)'),
                    ])
                    ->default('ltr')
                    ->required(),

                Toggle::make('is_active')
                    ->label(__('Active'))
                    ->default(true),

                Toggle::make('is_default')
                    ->label(__('Default'))
                    ->helperText(__('Setting this will unset other defaults')),

                TextInput::make('sort_order')
                    ->label(__('Sort Order'))
                    ->numeric()
                    ->default(0)
                    ->minValue(0),
            ]);
    }
}
