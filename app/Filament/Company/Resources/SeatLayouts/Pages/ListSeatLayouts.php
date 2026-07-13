<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SeatLayouts\Pages;

use App\Filament\Company\Resources\SeatLayouts\SeatLayoutResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSeatLayouts extends ListRecords
{
    protected static string $resource = SeatLayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
