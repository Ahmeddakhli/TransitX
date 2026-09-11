<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\CharterRequestResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Website\Filament\Resources\CharterRequestResource;

class EditCharterRequest extends EditRecord
{
    protected static string $resource = CharterRequestResource::class;
}
