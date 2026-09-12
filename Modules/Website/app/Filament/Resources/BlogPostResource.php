<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Website\Filament\Resources\BlogPostResource\Pages\CreateBlogPost;
use Modules\Website\Filament\Resources\BlogPostResource\Pages\EditBlogPost;
use Modules\Website\Filament\Resources\BlogPostResource\Pages\ListBlogPosts;
use Modules\Website\Filament\Resources\BlogPostResource\Schemas\BlogPostForm;
use Modules\Website\Filament\Resources\BlogPostResource\Tables\BlogPostsTable;
use Modules\Website\Models\BlogPost;

class BlogPostResource extends Resource
{
    protected static ?string $model = BlogPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    public static function getNavigationLabel(): string
    {
        return __('Blog Posts');
    }

    public static function getModelLabel(): string
    {
        return __('Blog Post');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog Posts');
    }

    public static function form(Schema $schema): Schema
    {
        return BlogPostForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BlogPostsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlogPosts::route('/'),
            'create' => CreateBlogPost::route('/create'),
            'edit' => EditBlogPost::route('/{record}/edit'),
        ];
    }
}
