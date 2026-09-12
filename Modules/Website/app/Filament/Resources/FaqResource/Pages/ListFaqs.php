<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\FaqResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Website\Filament\Resources\FaqResource;

class ListFaqs extends ListRecords
{
    protected static string $resource = FaqResource::class;
}
