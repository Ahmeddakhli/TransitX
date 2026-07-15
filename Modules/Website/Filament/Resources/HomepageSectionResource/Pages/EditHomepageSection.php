<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\HomepageSectionResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Website\Filament\Resources\HomepageSectionResource;

class EditHomepageSection extends EditRecord
{
    protected static string $resource = HomepageSectionResource::class;
}
