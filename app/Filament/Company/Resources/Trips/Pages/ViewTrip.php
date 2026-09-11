<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Trips\Pages;

use App\Filament\Company\Resources\Trips\TripResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only trip view. Drivers cannot edit trips, so this is where they reach
 * a trip and its passenger manifest.
 */
class ViewTrip extends ViewRecord
{
    protected static string $resource = TripResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Hidden automatically for roles the TripPolicy denies update to.
            EditAction::make(),
        ];
    }
}
