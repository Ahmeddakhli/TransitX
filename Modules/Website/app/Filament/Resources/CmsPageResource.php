<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Website\Filament\Resources\CmsPageResource\Pages\CreateCmsPage;
use Modules\Website\Filament\Resources\CmsPageResource\Pages\EditCmsPage;
use Modules\Website\Filament\Resources\CmsPageResource\Pages\ListCmsPages;
use Modules\Website\Filament\Resources\CmsPageResource\Schemas\CmsPageForm;
use Modules\Website\Filament\Resources\CmsPageResource\Tables\CmsPagesTable;
use Modules\Website\Models\CmsPage;

class CmsPageResource extends Resource
{
    protected static ?string $model = CmsPage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function getNavigationLabel(): string
    {
        return __('CMS Pages');
    }

    public static function getModelLabel(): string
    {
        return __('CMS Page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('CMS Pages');
    }

    public static function form(Schema $schema): Schema
    {
        return CmsPageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CmsPagesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCmsPages::route('/'),
            'create' => CreateCmsPage::route('/create'),
            'edit' => EditCmsPage::route('/{record}/edit'),
        ];
    }
}
