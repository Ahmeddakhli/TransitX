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
                    TextEntry::make('reference_number')->label(__('Reference'))->copyable(),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('created_at')->label(__('Booked at'))->dateTime('Y-m-d H:i'),
                ]),

            Section::make('Passenger')
                ->columns(3)
                ->schema([
                    TextEntry::make('passenger.user.name')->label(__('Name'))->placeholder('—'),
                    TextEntry::make('passenger.user.phone')->label(__('Phone'))->placeholder('—'),
                    TextEntry::make('passenger.user.email')->label(__('Email'))->placeholder('—'),
                ]),

            Section::make('Journey')
                ->columns(3)
                ->schema([
                    TextEntry::make('trip.reference_number')->label(__('Trip')),
                    TextEntry::make('trip.route.name')->label(__('Route'))->placeholder('—'),
                    TextEntry::make('trip.departure_date')->label(__('Departure'))->date(),
                    TextEntry::make('seat.label')->label(__('Seat'))->placeholder('—'),
                    TextEntry::make('pickupStop.station.name')->label(__('Pickup'))->placeholder('—'),
                    TextEntry::make('dropoffStop.station.name')->label(__('Drop-off'))->placeholder('—'),
                ]),

            Section::make('Payment')
                ->columns(3)
                ->schema([
                    TextEntry::make('payment_method')->label(__('Method'))->badge(),
                    // Integer piastres throughout — formatted, never divided
                    // into a float.
                    TextEntry::make('fare_amount')->label(__('Fare'))
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('discount_amount')->label(__('Discount'))
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('tax_amount')->label(__('Tax'))
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('total_amount')->label(__('Total'))->weight('bold')
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('paid_amount')->label(__('Paid'))
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('refunded_amount')->label(__('Refunded'))
                        ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    // placeholder(), not default(): default() substitutes the
                    // string *before* the dateTime formatter runs, so Carbon
                    // would try to parse the em dash and 500 the page.
                    TextEntry::make('pay_later_expires_at')->label(__('Pay-later cutoff'))->dateTime('Y-m-d H:i')->placeholder('—'),
                    TextEntry::make('cancellation_reason')->label(__('Cancellation reason'))->placeholder('—'),
                ]),
        ]);
    }
}
