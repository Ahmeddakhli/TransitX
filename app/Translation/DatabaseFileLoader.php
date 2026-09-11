<?php

declare(strict_types=1);

namespace App\Translation;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Translation\FileLoader;

class DatabaseFileLoader extends FileLoader
{
    /**
     * Create a new database-augmented file loader instance.
     *
     * @param  array<int, string>|string  $path
     */
    public function __construct(Filesystem $files, array|string $path)
    {
        parent::__construct($files, $path);
    }

    /**
     * Load the messages for the given locale and group, merging
     * file-based translations with database overrides.
     *
     * Database translations with non-null values override file translations.
     *
     * @return array<string, mixed>
     */
    public function load($locale, $group, $namespace = null): array
    {
        // First, load the file-based translations as usual
        $fileLines = parent::load($locale, $group, $namespace);

        // Then, merge database translations on top (DB values override file values)
        try {
            $dbLines = DB::table('translations')
                ->join('languages', 'translations.language_id', '=', 'languages.id')
                ->where('languages.code', $locale)
                ->where('languages.is_active', true)
                ->where('translations.group', $group)
                ->pluck('value', 'key')
                ->filter(fn (?string $value): bool => $value !== null)
                ->toArray();

            return array_merge($fileLines, $dbLines);
        } catch (\Exception $e) {
            // Tables might not exist yet (before migrations are run)
            return $fileLines;
        }
    }
}
