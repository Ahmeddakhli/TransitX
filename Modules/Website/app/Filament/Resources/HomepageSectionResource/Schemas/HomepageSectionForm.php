<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\HomepageSectionResource\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class HomepageSectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('key')
                    ->options([
                        'hero' => 'Hero',
                        'how-it-works' => 'How It Works',
                        'testimonials' => 'Testimonials',
                        'app-banner' => 'App Banner',
                    ])
                    ->required(),
                KeyValue::make('content')
                    ->label(__('Section Content (JSON key-value pairs)'))
                    ->required(),
                TextInput::make('sort_order')
                    ->numeric()
                    ->default(0),
                Toggle::make('is_active')
                    ->default(true),
            ]);
    }
}
