<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Resources\Resource;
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

    public static function form(Schema $schema): Schema
    {
        return $schema;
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
