<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources\BlogPostResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Website\Filament\Resources\BlogPostResource;

class EditBlogPost extends EditRecord
{
    protected static string $resource = BlogPostResource::class;
}
