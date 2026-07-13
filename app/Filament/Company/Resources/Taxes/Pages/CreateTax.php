<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Taxes\Pages;

use App\Filament\Company\Resources\Taxes\TaxDefinitionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTax extends CreateRecord
{
    protected static string $resource = TaxDefinitionResource::class;
}
