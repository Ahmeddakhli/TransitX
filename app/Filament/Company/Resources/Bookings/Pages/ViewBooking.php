<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Bookings\Pages;

use App\Filament\Company\Resources\Bookings\BookingResource;
use Filament\Resources\Pages\ViewRecord;

class ViewBooking extends ViewRecord
{
    protected static string $resource = BookingResource::class;
}
