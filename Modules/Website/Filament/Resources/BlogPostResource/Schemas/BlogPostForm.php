<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\BlogPostResource\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BlogPostForm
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
                        Textarea::make('excerpt')
                            ->rows(3)
                            ->columnSpanFull(),
                        RichEditor::make('body')
                            ->required()
                            ->columnSpanFull(),
                    ]),
                Section::make('Arabic')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title_ar')
                            ->label('Title (Arabic)')
                            ->required()
                            ->maxLength(255),
                        RichEditor::make('body_ar')
                            ->label('Body (Arabic)')
                            ->required()
                            ->columnSpanFull(),
                    ]),
                Section::make('Media & Publishing')
                    ->columns(2)
                    ->schema([
                        FileUpload::make('cover_path')
                            ->label('Cover Image')
                            ->image(),
                        DateTimePicker::make('published_at'),
                        KeyValue::make('meta')
                            ->label('SEO Meta')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
