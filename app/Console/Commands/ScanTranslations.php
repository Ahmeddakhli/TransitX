<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Language;
use App\Models\Translation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ScanTranslations extends Command
{
    protected $signature = 'translation:scan
        {--lang= : Scan only for specific language code (e.g., en, ar)}
        {--dry-run : Preview changes without saving to database}';

    protected $description = 'Scan Blade/PHP files for translatable strings and add missing ones to the database';

    /**
     * Regex patterns to match Laravel translation function calls.
     */
    protected const PATTERNS = [
        "/__\([\"']([^\"']+)[\"']\)/",
        "/__\([\"']([^\"']+)[\"']\s*,\s*\[/",
        "/@lang\([\"']([^\"']+)[\"']\)/",
        "/trans\([\"']([^\"']+)[\"']\)/",
        "/\{\%\s+trans\s+[\"']([^\"']+)[\"']\s*\%\}/",
        "/\{\%\s+lang\s+[\"']([^\"']+)[\"']\s*\%\}/",
    ];

    /**
     * List of directory paths to scan.
     *
     * @var list<string>
     */
    protected array $scanDirectories;

    public function __construct()
    {
        parent::__construct();

        $this->scanDirectories = [
            app_path(),
            base_path('config'),
            base_path('Modules'),
            base_path('resources/views'),
            base_path('lang'),
            base_path('routes'),
        ];
    }

    public function handle(): int
    {
        $languageCode = $this->option('lang');
        $dryRun = $this->option('dry-run');

        // Determine which language to scan for
        $languages = $languageCode
            ? Language::where('code', $languageCode)->where('is_active', true)->get()
            : Language::where('is_active', true)->get();

        if ($languages->isEmpty()) {
            $this->warn('No active languages found. Please add languages first.');

            return Command::FAILURE;
        }

        // Collect all translation keys from files
        $fileKeys = $this->extractTranslationKeys();

        $this->info(sprintf('Found %d unique translation keys in source files.', count($fileKeys)));

        // Group keys by their group prefix
        $groupedKeys = $this->groupKeys($fileKeys);

        $totalAdded = 0;
        $totalSkipped = 0;

        foreach ($languages as $language) {
            $this->newLine();
            $this->info(sprintf('Processing language: %s (%s)', $language->name, $language->code));

            // Load existing lang file for this language to get initial values
            $langFileValues = $this->loadLangFileValues($language->code);

            $bar = $this->output->createProgressBar(count($groupedKeys));
            $bar->start();

            foreach ($groupedKeys as $group => $keys) {
                foreach ($keys as $key) {
                    // Check if translation already exists
                    $exists = Translation::where('language_id', $language->id)
                        ->where('group', $group)
                        ->where('key', $key)
                        ->exists();

                    if ($exists) {
                        $totalSkipped++;
                        continue;
                    }

                    // Derive the initial value from existing lang files if available
                    $value = $langFileValues[$group][$key] ?? null;

                    // For English without a lang file entry, use the key as the value
                    if ($value === null && $language->code === 'en') {
                        $value = $key;
                    }

                    if (! $dryRun) {
                        Translation::create([
                            'language_id' => $language->id,
                            'group' => $group,
                            'key' => $key,
                            'value' => $value,
                        ]);
                    }

                    $totalAdded++;
                }

                $bar->advance();
            }

            $bar->finish();
            $this->newLine();
        }

        $this->newLine(2);
        $this->info(sprintf(
            'Done! Added: %d, Already existed: %s',
            $totalAdded,
            $totalSkipped
        ));

        if ($dryRun) {
            $this->warn('This was a dry-run — no changes were saved to the database.');
        }

        return Command::SUCCESS;
    }

    /**
     * Extract all translation keys from the scanned files.
     *
     * @return array<int, string>
     */
    protected function extractTranslationKeys(): array
    {
        $keys = [];

        foreach ($this->scanDirectories as $dir) {
            if (! File::isDirectory($dir)) {
                continue;
            }

            $files = File::allFiles($dir);

            foreach ($files as $file) {
                $extension = $file->getExtension();

                if (! in_array($extension, ['php', 'blade.php'])) {
                    continue;
                }

                $content = $file->getContents();

                foreach (self::PATTERNS as $pattern) {
                    if (preg_match_all($pattern, $content, $matches)) {
                        foreach ($matches[1] as $match) {
                            // Skip complex expressions with dots that aren't simple keys
                            if ($this->isValidKey($match)) {
                                $keys[] = $match;
                            }
                        }
                    }
                }
            }
        }

        return array_unique($keys);
    }

    /**
     * Check if a string is a valid translation key (not a dynamic expression).
     */
    protected function isValidKey(string $key): bool
    {
        // Skip empty strings
        if (empty($key)) {
            return false;
        }

        // Skip strings that look like variable references or dynamic expressions
        if (preg_match('/^[:\$]/', $key)) {
            return false;
        }

        // Skip strings with complex interpolation like "Hello :name"
        // These are usually used as keys themselves (which is the short-key approach)
        return true;
    }

    /**
     * Group translation keys by their group (the part before the first dot).
     * Keys without dots are considered part of the "default" group.
     *
     * @param  array<int, string>  $keys
     * @return array<string, array<int, string>>
     */
    protected function groupKeys(array $keys): array
    {
        $grouped = [];

        foreach ($keys as $key) {
            // Keys like "website.Book a Trip" have an explicit group prefix
            $dotPos = strpos($key, '.');
            if ($dotPos !== false && ! str_contains($key, ' ')) {
                // The part before the first dot is the group
                $group = substr($key, 0, $dotPos);
                $actualKey = substr($key, $dotPos + 1);

                $grouped[$group][] = $actualKey;
            } else {
                // Keys without a dot prefix are likely from the "website" group
                // or they use the short-key approach where key == value
                // We'll auto-detect by checking existing lang files
                $group = $this->detectGroup($key);
                $grouped[$group][] = $key;
            }
        }

        // Deduplicate within groups
        foreach ($grouped as $group => $keys) {
            $grouped[$group] = array_unique($keys);
            sort($grouped[$group]);
        }

        return $grouped;
    }

    /**
     * Try to detect which group a key belongs to.
     * Falls back to 'website' which is the most common group.
     */
    protected function detectGroup(string $key): string
    {
        // Check lang files for this key
        $langFiles = [
            'website' => lang_path('en/website.php'),
            'notifications' => lang_path('en/notifications.php'),
            'auth' => lang_path('en/auth.php'),
            'validation' => lang_path('en/validation.php'),
            'pagination' => lang_path('en/pagination.php'),
            'passwords' => lang_path('en/passwords.php'),
        ];

        foreach ($langFiles as $group => $path) {
            if (File::exists($path)) {
                $lines = File::getRequire($path);

                if (is_array($lines) && array_key_exists($key, $lines)) {
                    return $group;
                }
            }
        }

        return 'website';
    }

    /**
     * Load existing lang file values for a given language.
     * Returns a 2D array: [group => [key => value, ...], ...]
     *
     * @return array<string, array<array-key, mixed>>
     */
    protected function loadLangFileValues(string $code): array
    {
        $values = [];

        $langDir = lang_path($code);

        if (! File::isDirectory($langDir)) {
            return $values;
        }

        foreach (File::files($langDir) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $group = $file->getBasename('.php');
            $lines = File::getRequire($file->getPathname());

            if (is_array($lines)) {
                $values[$group] = $lines;
            }
        }

        return $values;
    }
}
