<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\FaqResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Website\Filament\Resources\FaqResource;

class EditFaq extends EditRecord
{
    protected static string $resource = FaqResource::class;
}
