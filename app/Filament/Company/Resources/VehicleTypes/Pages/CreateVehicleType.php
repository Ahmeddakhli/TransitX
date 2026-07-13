<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\VehicleTypes\Pages;

use App\Filament\Company\Resources\VehicleTypes\VehicleTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVehicleType extends CreateRecord
{
    protected static string $resource = VehicleTypeResource::class;
}
