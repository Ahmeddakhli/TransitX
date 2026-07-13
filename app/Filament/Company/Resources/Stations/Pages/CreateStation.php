<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Stations\Pages;

use App\Filament\Company\Resources\Stations\StationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStation extends CreateRecord
{
    protected static string $resource = StationResource::class;
}
