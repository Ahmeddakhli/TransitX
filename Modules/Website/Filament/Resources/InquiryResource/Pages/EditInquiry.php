<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\InquiryResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Website\Filament\Resources\InquiryResource;

class EditInquiry extends EditRecord
{
    protected static string $resource = InquiryResource::class;
}
