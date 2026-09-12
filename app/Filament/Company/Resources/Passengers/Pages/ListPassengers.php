<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Passengers\Pages;

use App\Filament\Company\Resources\Passengers\PassengerResource;
use Filament\Resources\Pages\ListRecords;

class ListPassengers extends ListRecords
{
    protected static string $resource = PassengerResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
