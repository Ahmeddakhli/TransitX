<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Modules\Website\Filament\Resources\FaqResource\Pages\CreateFaq;
use Modules\Website\Filament\Resources\FaqResource\Pages\EditFaq;
use Modules\Website\Filament\Resources\FaqResource\Pages\ListFaqs;
use Modules\Website\Models\Faq;

/**
 * The BUS365 "Faq Question List" — ordered question/answer pairs rendered as
 * an accordion on the public site.
 */
class FaqResource extends Resource
{
    protected static ?string $model = Faq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;


    protected static ?string $recordTitleAttribute = 'question';

    public static function getNavigationLabel(): string
    {
        return __('FAQs');
    }

    public static function getModelLabel(): string
    {
        return __('FAQ');
    }

    public static function getPluralModelLabel(): string
    {
        return __('FAQs');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Website');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Question')->columns(2)->schema([
                TextInput::make('question')->required()->maxLength(250)->columnSpanFull(),
                TextInput::make('question_ar')->label(__('Question (Arabic)'))->maxLength(250)->columnSpanFull(),
            ]),
            Section::make('Answer')->schema([
                Textarea::make('answer')->required()->rows(5),
                Textarea::make('answer_ar')->label(__('Answer (Arabic)'))->rows(5),
            ]),
            Section::make('Publishing')->columns(2)->schema([
                TextInput::make('sort_order')
                    ->numeric()
                    ->default(0)
                    ->helperText('Lower numbers appear first.'),
                Toggle::make('is_published')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label(__('#'))->sortable()->alignEnd(),
                TextColumn::make('question')->searchable()->limit(70)->wrap(),
                IconColumn::make('is_published')->boolean()->label(__('Published')),
                TextColumn::make('updated_at')->dateTime('Y-m-d H:i')->sortable()->toggleable(),
            ])
            ->defaultSort('sort_order')
            ->filters([
                TernaryFilter::make('is_published')->label(__('Published')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFaqs::route('/'),
            'create' => CreateFaq::route('/create'),
            'edit' => EditFaq::route('/{record}/edit'),
        ];
    }
}
