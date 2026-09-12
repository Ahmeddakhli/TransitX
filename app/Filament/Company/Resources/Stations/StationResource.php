<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Stations;

use App\Filament\Company\Resources\Stations\Pages\CreateStation;
use App\Filament\Company\Resources\Stations\Pages\EditStation;
use App\Filament\Company\Resources\Stations\Pages\ListStations;
use App\Filament\Company\Resources\Stations\Schemas\StationForm;
use App\Filament\Company\Resources\Stations\Tables\StationsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Geography\Models\Station;

class StationResource extends Resource
{
    protected static ?string $model = Station::class;

    // Stations are global geography data (owned by City, no tenant_id column),
    // so this resource is not scoped to the current tenant. Without this,
    // Filament tries to resolve a non-existent Station->tenant relationship.
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function getNavigationLabel(): string
    {
        return __('Stations');
    }

    public static function getModelLabel(): string
    {
        return __('Station');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Stations');
    }

    public static function form(Schema $schema): Schema
    {
        return StationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StationsTable::configure($table);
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
            'index' => ListStations::route('/'),
            'create' => CreateStation::route('/create'),
            'edit' => EditStation::route('/{record}/edit'),
        ];
    }
}
