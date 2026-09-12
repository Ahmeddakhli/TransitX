<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Routes;

use App\Filament\Company\Resources\Routes\Pages\CreateRoute;
use App\Filament\Company\Resources\Routes\Pages\EditRoute;
use App\Filament\Company\Resources\Routes\Pages\ListRoutes;
use App\Filament\Company\Resources\Routes\Schemas\RouteForm;
use App\Filament\Company\Resources\Routes\Tables\RoutesTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Operations\Models\Route;

class RouteResource extends Resource
{
    protected static ?string $model = Route::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function getNavigationLabel(): string
    {
        return __('Routes');
    }

    public static function getModelLabel(): string
    {
        return __('Route');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Routes');
    }

    public static function form(Schema $schema): Schema
    {
        return RouteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RoutesTable::configure($table);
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
            'index' => ListRoutes::route('/'),
            'create' => CreateRoute::route('/create'),
            'edit' => EditRoute::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
