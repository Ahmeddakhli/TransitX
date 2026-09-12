<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Passengers;

use App\Filament\Company\Resources\Passengers\Pages\ListPassengers;
use App\Filament\Company\Resources\Passengers\Pages\ViewPassenger;
use App\Filament\Company\Resources\Passengers\RelationManagers\BookingsRelationManager;
use App\Filament\Company\Resources\Passengers\Schemas\PassengerInfolist;
use App\Filament\Company\Resources\Passengers\Tables\PassengersTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Booking\Models\Passenger;

/**
 * The BUS365 "Passenger List" screen, plus each passenger's booking history.
 *
 * Read-only. A passenger is a person with a user account; creating one from
 * the panel would mean minting credentials with no verified email or phone,
 * and the product creates passengers through registration, the booking funnel
 * and the counter-sale walk-in path instead. Editing is likewise left to the
 * passenger's own profile page so the audit trail stays honest.
 */
class PassengerResource extends Resource
{
    protected static ?string $model = Passenger::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 6;

    public static function getNavigationLabel(): string
    {
        return __('Passengers');
    }

    public static function getModelLabel(): string
    {
        return __('Passenger');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Passengers');
    }

    public static function infolist(Schema $schema): Schema
    {
        return PassengerInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PassengersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            BookingsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPassengers::route('/'),
            'view' => ViewPassenger::route('/{record}'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        // The list renders the linked user on every row.
        return parent::getEloquentQuery()->with('user:id,name,email,phone');
    }
}
