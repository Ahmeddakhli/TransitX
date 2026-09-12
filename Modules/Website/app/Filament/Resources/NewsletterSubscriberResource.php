<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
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

    /**
     * ViewNewsletterSubscriber previously rendered an empty page.
     */
    public static function getNavigationLabel(): string
    {
        return __('Newsletter Subscribers');
    }

    public static function getModelLabel(): string
    {
        return __('Newsletter Subscriber');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Newsletter Subscribers');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Subscriber')
                ->columns(2)
                ->schema([
                    TextEntry::make('email')->copyable(),
                    TextEntry::make('created_at')->label(__('Subscribed'))->dateTime('Y-m-d H:i'),
                ]),
        ]);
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
