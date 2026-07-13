<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Vehicles\Pages;

use App\Filament\Company\Resources\Vehicles\VehicleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVehicle extends CreateRecord
{
    protected static string $resource = VehicleResource::class;
}
