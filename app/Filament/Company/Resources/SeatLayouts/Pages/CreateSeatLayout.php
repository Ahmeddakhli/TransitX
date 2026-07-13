<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SeatLayouts\Pages;

use App\Filament\Company\Resources\SeatLayouts\SeatLayoutResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSeatLayout extends CreateRecord
{
    protected static string $resource = SeatLayoutResource::class;
}
