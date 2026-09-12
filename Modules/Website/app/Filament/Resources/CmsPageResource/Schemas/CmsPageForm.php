<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\CmsPageResource\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CmsPageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('English')
                    ->columns(2)
                    ->schema([
                        TextInput::make('slug')
                            ->required()
                            ->maxLength(100)
                            ->unique(ignoreRecord: true),
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255),
                        RichEditor::make('body')
                            ->required()
                            ->columnSpanFull(),
                    ]),
                Section::make('Arabic')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title_ar')
                            ->label(__('Title (Arabic)'))
                            ->required()
                            ->maxLength(255),
                        RichEditor::make('body_ar')
                            ->label(__('Body (Arabic)'))
                            ->required()
                            ->columnSpanFull(),
                    ]),
                Section::make('SEO & Publishing')
                    ->columns(2)
                    ->schema([
                        KeyValue::make('meta')
                            ->label(__('SEO Meta'))
                            ->columnSpanFull(),
                        Toggle::make('is_published')
                            ->default(false),
                    ]),
            ]);
    }
}
