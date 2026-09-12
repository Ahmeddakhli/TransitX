<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Bookings\Schemas;

use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Modules\Booking\Models\Booking;

/**
 * The BUS365 "ticket details / invoice" view.
 *
 * Several existing view-only resources (Payment, Wallet, Inquiry) register a
 * View page without an infolist, which renders a blank screen. This one is
 * explicit so the page actually shows the booking.
 */
class BookingInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ticket')
                ->columns(3)
                ->schema([
                    TextEntry::make('reference_number')->label('Reference')->copyable(),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('created_at')->label('Booked at')->dateTime('Y-m-d H:i'),
                ]),

            Section::make('Passenger')
                ->columns(3)
                ->schema([
                    TextEntry::make('passenger.user.name')->label('Name')->placeholder('—'),
                    TextEntry::make('passenger.user.phone')->label('Phone')->placeholder('—'),
                    TextEntry::make('passenger.user.email')->label('Email')->placeholder('—'),
                ]),

            Section::make('Journey')
                ->columns(3)
                ->schema([
                    TextEntry::make('trip.reference_number')->label('Trip'),
                    TextEntry::make('trip.route.name')->label('Route')->placeholder('—'),
                    TextEntry::make('trip.departure_date')->label('Departure')->date(),
                    TextEntry::make('seat.label')->label('Seat')->placeholder('—'),
                    TextEntry::make('pickupStop.station.name')->label('Pickup')->placeholder('—'),
                    TextEntry::make('dropoffStop.station.name')->label('Drop-off')->placeholder('—'),
                ]),

            Section::make('Payment')
                ->columns(3)
                ->schema([
                    TextEntry::make('payment_method')->label('Method')->badge(),
                    // Integer piastres throughout — formatted, never divided
                    // into a float.
                    TextEntry::make('fare_amount')->label('Fare')
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('discount_amount')->label('Discount')
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('tax_amount')->label('Tax')
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('total_amount')->label('Total')->weight('bold')
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('paid_amount')->label('Paid')
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('refunded_amount')->label('Refunded')
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    // placeholder(), not default(): default() substitutes the
                    // string *before* the dateTime formatter runs, so Carbon
                    // would try to parse the em dash and 500 the page.
                    TextEntry::make('pay_later_expires_at')->label('Pay-later cutoff')->dateTime('Y-m-d H:i')->placeholder('—'),
                    TextEntry::make('cancellation_reason')->label('Cancellation reason')->placeholder('—'),
                ]),
        ]);
    }
}
