<?php

declare(strict_types=1);

namespace App\Casts;

use App\Support\RichTextSanitizer;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * An attribute holding operator-authored HTML, sanitised in both directions.
 *
 * ## Why a cast rather than a mutator on each model
 *
 * The rule belongs to the *attribute*, not to the model or to any one write
 * path. Filament writes these fields, seeders write them, factories write them,
 * and a future import or API would too. A cast sits under all of them, so a
 * write path added later is covered without anybody remembering to cover it.
 *
 * ## Why it sanitises on read as well as on write
 *
 * Sanitising on write protects everything stored from now on. It does nothing
 * about what is already in the database, and those rows were written with no
 * filter at all. The alternatives were a one-off migration that rewrites every
 * existing body — destructive, irreversible, and wrong if the policy is later
 * corrected — or sanitising again on the way out.
 *
 * Reading through the sanitiser makes the stored value untrusted input, which
 * is what it is. It also means a policy change takes effect on the next render
 * rather than requiring the data to be rewritten, and that a row inserted by a
 * raw query or a database client cannot bypass the control.
 *
 * The cost is one parse per rendered body. These are CMS pages and blog posts
 * — a handful of KB, rendered a few times per request at most — and the parse
 * is bounded at 512 KB by the policy. If it ever shows up in a profile, the
 * answer is a cache on the rendered page, not a hole in the sanitiser.
 */
/**
 * `CastsAttributes` is generic over what the cast reads and writes. Both are a
 * nullable string here: HTML in, sanitised HTML out.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class SanitizedHtml implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->sanitizer()->sanitize((string) $value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->sanitizer()->sanitize((string) $value);
    }

    /**
     * Resolved from the container so the parser and its compiled policy are
     * built once per request rather than once per attribute per model.
     */
    private function sanitizer(): RichTextSanitizer
    {
        return app(RichTextSanitizer::class);
    }
}
