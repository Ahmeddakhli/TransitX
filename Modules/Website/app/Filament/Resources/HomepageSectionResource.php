<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Website\Filament\Resources\HomepageSectionResource\Pages\CreateHomepageSection;
use Modules\Website\Filament\Resources\HomepageSectionResource\Pages\EditHomepageSection;
use Modules\Website\Filament\Resources\HomepageSectionResource\Pages\ListHomepageSections;
use Modules\Website\Filament\Resources\HomepageSectionResource\Schemas\HomepageSectionForm;
use Modules\Website\Filament\Resources\HomepageSectionResource\Tables\HomepageSectionsTable;
use Modules\Website\Models\HomepageSection;

class HomepageSectionResource extends Resource
{
    protected static ?string $model = HomepageSection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function getNavigationLabel(): string
    {
        return __('Homepage Sections');
    }

    public static function getModelLabel(): string
    {
        return __('Homepage Section');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Homepage Sections');
    }

    public static function form(Schema $schema): Schema
    {
        return HomepageSectionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return HomepageSectionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHomepageSections::route('/'),
            'create' => CreateHomepageSection::route('/create'),
            'edit' => EditHomepageSection::route('/{record}/edit'),
        ];
    }
}
