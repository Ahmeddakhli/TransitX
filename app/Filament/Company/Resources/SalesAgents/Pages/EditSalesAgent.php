<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SalesAgents\Pages;

use App\Filament\Company\Resources\SalesAgents\SalesAgentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSalesAgent extends EditRecord
{
    protected static string $resource = SalesAgentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
