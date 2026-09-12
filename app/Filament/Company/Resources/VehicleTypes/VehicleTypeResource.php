<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\VehicleTypes;

use App\Filament\Company\Resources\VehicleTypes\Pages\CreateVehicleType;
use App\Filament\Company\Resources\VehicleTypes\Pages\EditVehicleType;
use App\Filament\Company\Resources\VehicleTypes\Pages\ListVehicleTypes;
use App\Filament\Company\Resources\VehicleTypes\Schemas\VehicleTypeForm;
use App\Filament\Company\Resources\VehicleTypes\Tables\VehicleTypesTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Fleet\Models\VehicleType;

class VehicleTypeResource extends Resource
{
    protected static ?string $model = VehicleType::class;

    // Vehicle types are global reference data (no tenant_id column), so this
    // resource is not scoped to the current tenant. Without this, Filament
    // tries to resolve a non-existent VehicleType->tenant relationship.
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function getNavigationLabel(): string
    {
        return __('Vehicle Types');
    }

    public static function getModelLabel(): string
    {
        return __('Vehicle Type');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Vehicle Types');
    }

    public static function form(Schema $schema): Schema
    {
        return VehicleTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VehicleTypesTable::configure($table);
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
            'index' => ListVehicleTypes::route('/'),
            'create' => CreateVehicleType::route('/create'),
            'edit' => EditVehicleType::route('/{record}/edit'),
        ];
    }
}
