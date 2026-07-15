<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\NewsletterSubscriberResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Website\Filament\Resources\NewsletterSubscriberResource;

class ListNewsletterSubscribers extends ListRecords
{
    protected static string $resource = NewsletterSubscriberResource::class;
}
