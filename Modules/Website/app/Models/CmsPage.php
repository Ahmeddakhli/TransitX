<?php

declare(strict_types=1);

namespace Modules\Website\Models;

use App\Casts\SanitizedHtml;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $slug
 * @property string $title
 * @property string $title_ar
 * @property string $body
 * @property string $body_ar
 * @property array<string, mixed>|null $meta
 * @property bool $is_published
 */
class CmsPage extends BaseModel
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'slug',
        'title',
        'title_ar',
        'body',
        'body_ar',
        'meta',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'is_published' => 'boolean',
            // Rendered with {!! !!} on a public page, so it is sanitised at
            // the boundary instead. See App\Casts\SanitizedHtml.
            'body' => SanitizedHtml::class,
            'body_ar' => SanitizedHtml::class,
        ];
    }
}
