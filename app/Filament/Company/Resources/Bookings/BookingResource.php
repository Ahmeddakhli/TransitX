<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Bookings;

use App\Filament\Company\Resources\Bookings\Pages\ListBookings;
use App\Filament\Company\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Company\Resources\Bookings\Schemas\BookingInfolist;
use App\Filament\Company\Resources\Bookings\Tables\BookingsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Booking\Models\Booking;

/**
 * Ticket management — the BUS365 "Ticket List", "Cancel List" and "Refund
 * List" screens.
 *
 * Deliberately read-only plus two guarded actions. Bookings are created by the
 * booking funnel and the counter-sale action, and every state change runs
 * through a domain Action so the wallet, commission ledger and seat inventory
 * stay consistent. A Filament edit form would let an operator move a booking
 * to "confirmed" without any of that happening, so no Create or Edit page is
 * registered. BookingPolicy already declares managers() as empty for the same
 * reason.
 */
class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;


    protected static ?string $recordTitleAttribute = 'reference_number';

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('Ticket');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tickets');
    }

    public static function getNavigationLabel(): string
    {
        return __('Tickets');
    }

    public static function infolist(Schema $schema): Schema
    {
        return BookingInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BookingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookings::route('/'),
            'view' => ViewBooking::route('/{record}'),
        ];
    }

    /**
     * Eager-load what the table renders. Without this the list issues a query
     * per row for the passenger name, trip reference and route.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'passenger:id,user_id',
                'passenger.user:id,name,phone',
                'trip:id,reference_number,route_id,departure_date',
                'trip.route:id,name',
                'seat:id,label',
            ]);
    }
}
