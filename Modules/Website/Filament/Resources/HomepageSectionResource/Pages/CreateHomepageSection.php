<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\HomepageSectionResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Website\Filament\Resources\HomepageSectionResource;

class CreateHomepageSection extends CreateRecord
{
    protected static string $resource = HomepageSectionResource::class;
}
