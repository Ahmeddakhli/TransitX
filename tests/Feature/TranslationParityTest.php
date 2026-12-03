<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/**
 * Translation parity.
 *
 * Arabic is TransitX's primary language, not a translation of English, so a
 * missing Arabic string is a product defect rather than a cosmetic gap. Laravel
 * silently falls back to the key — which renders readable English — so nothing
 * fails at runtime and nobody notices. That is exactly why this has to be a
 * test: before it existed, **all 429 user-facing strings fell back to English
 * in Arabic mode** because no lang/ar.json existed at all.
 *
 * The test scans the source rather than trusting the language files, so a newly
 * added `__('Some new string')` fails until it is translated.
 */

/**
 * Every literal string passed to __(), trans() or @lang() in application code.
 *
 * @return list<string>
 */
function referencedTranslationStrings(): array
{
    $roots = [base_path('app'), base_path('Modules'), base_path('resources')];
    $found = [];

    foreach ($roots as $root) {
        if (! File::isDirectory($root)) {
            continue;
        }

        foreach (File::allFiles($root) as $file) {
            if (! in_array($file->getExtension(), ['php'], true)
                && ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $path = $file->getPathname();

            // Tests may reference throwaway strings; vendor is not ours.
            if (str_contains($path, '/tests/') || str_contains($path, '/vendor/')) {
                continue;
            }

            $source = (string) file_get_contents($path);

            // `trans_choice` is listed explicitly. It was previously invisible
            // to this scan — `trans\(` does not match `trans_choice\(` — so a
            // pluralised string could be missing its Arabic forms and nothing
            // would fail. Arabic has six plural forms, which makes that a
            // worse gap than it sounds.
            preg_match_all(
                '/(?:__|trans_choice|trans|@lang)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'|(?:__|trans_choice|trans|@lang)\(\s*"((?:[^"\\\\]|\\\\.)*)"/',
                $source,
                $matches,
                PREG_SET_ORDER,
            );

            foreach ($matches as $match) {
                $key = $match[1] !== '' ? $match[1] : ($match[2] ?? '');
                $key = str_replace(["\\'", '\\"'], ["'", '"'], $key);

                if ($key === '') {
                    continue;
                }

                // Dotted keys live in lang/<locale>/<group>.php, not the JSON
                // files this test governs.
                if (preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $key) === 1) {
                    continue;
                }

                $found[$key] = true;
            }
        }
    }

    return array_keys($found);
}

/**
 * @return array<string, string>
 */
function loadJsonTranslations(string $locale): array
{
    $path = base_path("lang/{$locale}.json");

    if (! File::exists($path)) {
        return [];
    }

    /** @var array<string, string> $decoded */
    $decoded = json_decode((string) File::get($path), true, 512, JSON_THROW_ON_ERROR);

    return $decoded;
}

it('has an Arabic translation file', function (): void {
    expect(File::exists(base_path('lang/ar.json')))->toBeTrue(
        'lang/ar.json is missing — every string would silently fall back to English.',
    );
});

it('translates every string the application actually uses into Arabic', function (): void {
    $referenced = referencedTranslationStrings();
    $arabic = loadJsonTranslations('ar');

    $missing = array_values(array_diff($referenced, array_keys($arabic)));

    expect($missing)->toBe([], sprintf(
        "%d string(s) have no Arabic translation:\n  - %s",
        count($missing),
        implode("\n  - ", array_slice($missing, 0, 25)),
    ));
});

it('keeps Arabic and English key sets identical', function (): void {
    $arabic = array_keys(loadJsonTranslations('ar'));
    $english = array_keys(loadJsonTranslations('en'));

    sort($arabic);
    sort($english);

    expect($arabic)->toBe($english);
});

it('has no empty Arabic translations', function (): void {
    // An empty value is worse than a missing one: Laravel returns the empty
    // string, so the label vanishes from the page entirely.
    $empty = array_keys(array_filter(
        loadJsonTranslations('ar'),
        fn (string $value): bool => trim($value) === '',
    ));

    expect($empty)->toBe([]);
});

it('leaves no Arabic entry still written in English', function (): void {
    // A value identical to its key means the string was copied in as a
    // placeholder and never translated.
    $untranslated = [];

    foreach (loadJsonTranslations('ar') as $key => $value) {
        // Short symbols and codes legitimately match (e.g. "EGP" stays "EGP"
        // in some contexts), so only flag real sentences.
        if ($key === $value && mb_strlen($key) > 3) {
            $untranslated[] = $key;
        }
    }

    expect($untranslated)->toBe([]);
});

it('preserves every placeholder in the Arabic translation', function (): void {
    // :name, :amount and friends are substituted by Laravel. Dropping or
    // renaming one in translation prints the literal token to the customer.
    $broken = [];

    foreach (loadJsonTranslations('ar') as $key => $value) {
        preg_match_all('/:[a-z_]+/', $key, $inKey);
        preg_match_all('/:[a-z_]+/', $value, $inValue);

        $expected = array_unique($inKey[0]);
        $actual = array_unique($inValue[0]);

        sort($expected);
        sort($actual);

        if ($expected !== $actual) {
            $broken[$key] = ['expected' => $expected, 'found' => $actual];
        }
    }

    expect($broken)->toBe([]);
});

it('carries no orphaned Arabic keys', function (): void {
    // Strings nobody references are dead weight that drifts out of date and
    // makes the parity numbers look better than they are.
    $referenced = referencedTranslationStrings();
    $orphans = array_values(array_diff(array_keys(loadJsonTranslations('ar')), $referenced));

    expect($orphans)->toBe([]);
});

it('keeps the grouped translation files in parity too', function (): void {
    // lang/ar/*.php and lang/en/*.php sit alongside the JSON files.
    $arFiles = collect(File::files(base_path('lang/ar')))->map->getFilename()->sort()->values()->all();
    $enFiles = collect(File::files(base_path('lang/en')))->map->getFilename()->sort()->values()->all();

    expect($arFiles)->toBe($enFiles);

    foreach ($arFiles as $filename) {
        $ar = require base_path("lang/ar/{$filename}");
        $en = require base_path("lang/en/{$filename}");

        $arKeys = array_keys(\Illuminate\Support\Arr::dot($ar));
        $enKeys = array_keys(\Illuminate\Support\Arr::dot($en));

        sort($arKeys);
        sort($enKeys);

        expect($arKeys)->toBe($enKeys, "lang/*/{$filename} key sets differ");
    }
});

it('ships Arabic as the default locale', function (): void {
    // Asserted against the committed defaults rather than config('app.locale'),
    // which reflects whatever APP_LOCALE a developer has in their gitignored
    // .env. What matters is what a fresh deployment gets.
    $config = (string) file_get_contents(base_path('config/app.php'));
    $envExample = (string) file_get_contents(base_path('.env.example'));

    expect($config)->toContain("env('APP_LOCALE', 'ar')")
        // The fallback stays English so a gap degrades to readable text rather
        // than printing a raw key at a customer.
        ->and($config)->toContain("env('APP_FALLBACK_LOCALE', 'en')")
        ->and($envExample)->toContain('APP_LOCALE=ar');
});
