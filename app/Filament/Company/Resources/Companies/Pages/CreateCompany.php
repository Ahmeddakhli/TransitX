<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Companies\Pages;

use App\Filament\Company\Resources\Companies\CompanyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCompany extends CreateRecord
{
    protected static string $resource = CompanyResource::class;
}
