<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\FaqResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Website\Filament\Resources\FaqResource;

class CreateFaq extends CreateRecord
{
    protected static string $resource = FaqResource::class;
}
