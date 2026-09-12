<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Trips;

use App\Filament\Company\Resources\Trips\Pages\CreateTrip;
use App\Filament\Company\Resources\Trips\Pages\EditTrip;
use App\Filament\Company\Resources\Trips\Pages\ListTrips;
use App\Filament\Company\Resources\Trips\Pages\ViewTrip;
use App\Filament\Company\Resources\Trips\RelationManagers\PassengersRelationManager;
use App\Filament\Company\Resources\Trips\Schemas\TripForm;
use App\Filament\Company\Resources\Trips\Tables\TripsTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Operations\Models\Trip;

class TripResource extends Resource
{
    protected static ?string $model = Trip::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function getModelLabel(): string
    {
        return __('Trip');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Trips');
    }

    public static function form(Schema $schema): Schema
    {
        return TripForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TripsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PassengersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrips::route('/'),
            'create' => CreateTrip::route('/create'),
            'view' => ViewTrip::route('/{record}'),
            'edit' => EditTrip::route('/{record}/edit'),
        ];
    }

    /**
     * Drivers only ever see the trips assigned to them. Applied to the list
     * query; TripPolicy::view() enforces the same rule per record so a
     * hand-typed URL cannot bypass it.
     */
    public static function getEloquentQuery(): Builder
    {
        return static::scopeQueryToDriver(parent::getEloquentQuery());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return static::scopeQueryToDriver(
            parent::getRecordRouteBindingEloquentQuery()
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ])
        );
    }

    /**
     * Narrow a trip query to the signed-in driver's own trips, if they are one.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected static function scopeQueryToDriver(Builder $query): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->isDriverOnly()) {
            return $query;
        }

        // A driver-only user with no Driver row must see nothing, not everything.
        return $query->where('driver_id', $user->driverId() ?? '');
    }

    /**
     * Drivers get a self-referential label, since the list only ever holds
     * their own trips.
     */
    public static function getNavigationLabel(): string
    {
        $user = auth()->user();

        return $user instanceof User && $user->isDriverOnly()
            ? __('My Trips')
            : __('Trips');
    }
}
