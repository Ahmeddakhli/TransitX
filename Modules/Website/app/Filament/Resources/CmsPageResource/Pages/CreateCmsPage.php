<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\CmsPageResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Website\Filament\Resources\CmsPageResource;

class CreateCmsPage extends CreateRecord
{
    protected static string $resource = CmsPageResource::class;
}
