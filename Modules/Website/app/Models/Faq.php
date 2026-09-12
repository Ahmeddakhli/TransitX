<?php

declare(strict_types=1);

namespace Modules\Website\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * A single published question and answer.
 *
 * @property string $question
 * @property string $answer
 */
class Faq extends BaseModel
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'question',
        'question_ar',
        'answer',
        'answer_ar',
        'sort_order',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Faq>  $query
     * @return Builder<Faq>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->orderBy('sort_order');
    }

    /**
     * Question in the active locale, falling back to English when the Arabic
     * translation has not been filled in.
     */
    public function localisedQuestion(): string
    {
        return app()->getLocale() === 'ar' && ! empty($this->question_ar)
            ? (string) $this->question_ar
            : $this->question;
    }

    public function localisedAnswer(): string
    {
        return app()->getLocale() === 'ar' && ! empty($this->answer_ar)
            ? (string) $this->answer_ar
            : $this->answer;
    }
}
