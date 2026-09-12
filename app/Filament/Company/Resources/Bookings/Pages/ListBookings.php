<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Bookings\Pages;

use App\Filament\Company\Resources\Bookings\BookingResource;
use Filament\Resources\Pages\ListRecords;

class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;

    // No CreateAction: tickets are issued by the booking funnel and the
    // counter-sale action, never typed in by hand.
    protected function getHeaderActions(): array
    {
        return [];
    }
}
