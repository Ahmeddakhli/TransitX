<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Trips\Pages;

use App\Filament\Company\Resources\Trips\TripResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTrip extends CreateRecord
{
    protected static string $resource = TripResource::class;
}
