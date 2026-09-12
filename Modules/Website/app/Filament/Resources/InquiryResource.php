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
use Modules\Website\Filament\Resources\InquiryResource\Pages\EditInquiry;
use Modules\Website\Filament\Resources\InquiryResource\Pages\ListInquiries;
use Modules\Website\Filament\Resources\InquiryResource\Pages\ViewInquiry;
use Modules\Website\Filament\Resources\InquiryResource\Tables\InquiriesTable;
use Modules\Website\Models\Inquiry;

class InquiryResource extends Resource
{
    protected static ?string $model = Inquiry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    /**
     * ViewInquiry and EditInquiry previously rendered empty pages, so a contact
     * message could be listed but never actually read.
     */
    public static function getNavigationLabel(): string
    {
        return __('Inquiries');
    }

    public static function getModelLabel(): string
    {
        return __('Inquiry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Inquiries');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('From')
                ->columns(3)
                ->schema([
                    TextEntry::make('name'),
                    TextEntry::make('email')->copyable()->placeholder('—'),
                    TextEntry::make('phone')->copyable()->placeholder('—'),
                ]),

            Section::make('Message')
                ->schema([
                    TextEntry::make('subject')->placeholder('—'),
                    TextEntry::make('message')->label(__(''))->prose()->placeholder('—'),
                    TextEntry::make('created_at')->label(__('Received'))->dateTime('Y-m-d H:i'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return InquiriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInquiries::route('/'),
            'view' => ViewInquiry::route('/{record}'),
            'edit' => EditInquiry::route('/{record}/edit'),
        ];
    }
}
