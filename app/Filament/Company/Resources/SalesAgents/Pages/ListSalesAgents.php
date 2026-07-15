<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SalesAgents\Pages;

use App\Filament\Company\Resources\SalesAgents\SalesAgentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSalesAgents extends ListRecords
{
    protected static string $resource = SalesAgentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
