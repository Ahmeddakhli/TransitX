<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SeatLayouts\Pages;

use App\Filament\Company\Resources\SeatLayouts\SeatLayoutResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSeatLayout extends EditRecord
{
    protected static string $resource = SeatLayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
