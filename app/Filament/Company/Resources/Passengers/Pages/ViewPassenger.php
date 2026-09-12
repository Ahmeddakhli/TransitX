<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Passengers\Pages;

use App\Filament\Company\Resources\Passengers\PassengerResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPassenger extends ViewRecord
{
    protected static string $resource = PassengerResource::class;
}
