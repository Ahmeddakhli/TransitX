<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SalesAgents\Pages;

use App\Filament\Company\Resources\SalesAgents\SalesAgentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSalesAgent extends CreateRecord
{
    protected static string $resource = SalesAgentResource::class;
}
