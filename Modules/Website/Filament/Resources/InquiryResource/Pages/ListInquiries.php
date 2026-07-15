<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\InquiryResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Website\Filament\Resources\InquiryResource;

class ListInquiries extends ListRecords
{
    protected static string $resource = InquiryResource::class;
}
