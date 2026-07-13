<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Taxes\Pages;

use App\Filament\Company\Resources\Taxes\TaxDefinitionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTax extends EditRecord
{
    protected static string $resource = TaxDefinitionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
