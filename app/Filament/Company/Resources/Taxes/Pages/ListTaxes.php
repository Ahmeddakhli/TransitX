<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Taxes\Pages;

use App\Filament\Company\Resources\Taxes\TaxDefinitionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTaxes extends ListRecords
{
    protected static string $resource = TaxDefinitionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
