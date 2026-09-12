<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SeatLayouts;

use App\Filament\Company\Resources\SeatLayouts\Pages\CreateSeatLayout;
use App\Filament\Company\Resources\SeatLayouts\Pages\EditSeatLayout;
use App\Filament\Company\Resources\SeatLayouts\Pages\ListSeatLayouts;
use App\Filament\Company\Resources\SeatLayouts\Schemas\SeatLayoutForm;
use App\Filament\Company\Resources\SeatLayouts\Tables\SeatLayoutsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Fleet\Models\SeatLayout;

class SeatLayoutResource extends Resource
{
    protected static ?string $model = SeatLayout::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 40;

    public static function getNavigationLabel(): string
    {
        return __('Seat Layouts');
    }

    public static function getModelLabel(): string
    {
        return __('Seat Layout');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Seat Layouts');
    }

    public static function form(Schema $schema): Schema
    {
        return SeatLayoutForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SeatLayoutsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSeatLayouts::route('/'),
            'create' => CreateSeatLayout::route('/create'),
            'edit' => EditSeatLayout::route('/{record}/edit'),
        ];
    }
}
