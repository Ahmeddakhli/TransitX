<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Routes\Pages;

use App\Filament\Company\Resources\Routes\RouteResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRoute extends CreateRecord
{
    protected static string $resource = RouteResource::class;
}
