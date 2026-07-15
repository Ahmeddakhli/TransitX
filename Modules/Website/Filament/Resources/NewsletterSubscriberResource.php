<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Website\Filament\Resources\NewsletterSubscriberResource\Pages\ListNewsletterSubscribers;
use Modules\Website\Filament\Resources\NewsletterSubscriberResource\Pages\ViewNewsletterSubscriber;
use Modules\Website\Filament\Resources\NewsletterSubscriberResource\Tables\NewsletterSubscribersTable;
use Modules\Website\Models\NewsletterSubscriber;

class NewsletterSubscriberResource extends Resource
{
    protected static ?string $model = NewsletterSubscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return NewsletterSubscribersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsletterSubscribers::route('/'),
            'view' => ViewNewsletterSubscriber::route('/{record}'),
        ];
    }
}
