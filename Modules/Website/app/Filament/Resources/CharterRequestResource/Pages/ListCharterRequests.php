<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\CharterRequestResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Website\Filament\Resources\CharterRequestResource;

class ListCharterRequests extends ListRecords
{
    protected static string $resource = CharterRequestResource::class;
}
