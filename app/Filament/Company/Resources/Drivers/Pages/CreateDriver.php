<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Drivers\Pages;

use App\Filament\Company\Resources\Drivers\DriverResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDriver extends CreateRecord
{
    protected static string $resource = DriverResource::class;
}
