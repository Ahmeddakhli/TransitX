<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\CmsPageResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Website\Filament\Resources\CmsPageResource;

class EditCmsPage extends EditRecord
{
    protected static string $resource = CmsPageResource::class;
}
