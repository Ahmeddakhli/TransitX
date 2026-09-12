<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/**
 * No hardcoded user-facing text in Blade views.
 *
 * TranslationParityTest proves every string that *is* wrapped in `__()` has an
 * Arabic translation. It cannot see a string that was never wrapped at all, and
 * that turned out to be the larger hole: 270 literals across 18 views, the
 * entire checkout page among them. The Arabic site rendered its own revenue
 * path in English while the parity test reported 100% coverage, because 100%
 * of the *wrapped* strings were indeed translated.
 *
 * This test closes that gap from the other side: it reads the markup and fails
 * on any English prose that a user could see.
 */

/**
 * Source with everything that is not rendered prose removed.
 */
function renderableMarkup(string $source): string
{
    // Blade comments, HTML comments, script, style and raw PHP blocks are
    // never shown to anyone.
    $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
    $source = (string) preg_replace('/<!--.*?-->/s', '', $source);
    $source = (string) preg_replace('/<script[\s\S]*?<\/script>/i', '', $source);
    $source = (string) preg_replace('/<style[\s\S]*?<\/style>/i', '', $source);
    $source = (string) preg_replace('/@php[\s\S]*?@endphp/', '', $source);

    return $source;
}

/**
 * Prose is a run of at least two letters that is not a code-shaped token.
 */
function looksLikeProse(string $text): bool
{
    $text = trim($text);

    // Units, currency codes and acronyms read the same in both languages.
    $ignore = ['EGP', 'ID', 'OK', 'N/A', 'PDF', 'CSV', 'SMS', 'QR', 'VAT', 'km', 'kg'];

    // Proper nouns are not translated on purpose — an Arabic value identical
    // to its English key is exactly what the parity test rejects.
    $brands = [
        'Facebook', 'Instagram', 'LinkedIn', 'WhatsApp', 'Twitter', 'X', 'YouTube',
        'TikTok', 'App Store', 'Google Play', 'Visa', 'Visa/MC', 'Mastercard',
        'Stripe', 'Paymob', 'TransitX', 'Vodafone', 'Etisalat', 'Orange', 'English',
    ];

    if (mb_strlen($text) < 2 || in_array($text, $ignore, true) || in_array($text, $brands, true)) {
        return false;
    }

    if (preg_match('/[A-Za-z]{2}/', $text) !== 1) {
        return false;
    }

    // An HTML entity is markup, not words.
    if (preg_match('/^&[a-zA-Z]+;$/', $text) === 1) {
        return false;
    }

    // A format mask such as "+20XXXXXXXXX": once digits and punctuation are
    // gone, nothing remains but one letter repeated.
    $letters = (string) preg_replace('/[^A-Za-z]/', '', $text);
    if ($letters !== '' && count(array_unique(str_split(strtolower($letters)))) === 1) {
        return false;
    }

    // Symbol runs, numbers and identifier-shaped tokens (snake_case, paths).
    if (preg_match('/^[\W\d\s]+$/u', $text) === 1) {
        return false;
    }

    return ! (preg_match('/^[a-z0-9_.\-\/]+$/', $text) === 1 && ! str_contains($text, ' '));
}

/**
 * @return list<array{file: string, line: int, text: string}>
 */
function hardcodedStrings(string $path): array
{
    $markup = renderableMarkup((string) file_get_contents($path));
    $hits = [];

    foreach (explode("\n", $markup) as $number => $line) {
        // Text nodes. The `(?<!-)` guard keeps `->property` out of it: the
        // arrow's `>` would otherwise open what looks like a text node.
        if (preg_match_all('/(?<!-)>([^<>{}@\n]+)</', $line, $matches) > 0) {
            foreach ($matches[1] as $text) {
                if (looksLikeProse($text)) {
                    $hits[] = ['file' => $path, 'line' => $number + 1, 'text' => trim($text)];
                }
            }
        }

        // Attributes a user reads: a placeholder-only field is also the one
        // case where the text is the field's entire accessible name.
        foreach (['placeholder', 'title', 'alt', 'aria-label'] as $attr) {
            if (preg_match_all('/' . $attr . '="([^"{}@]+)"/', $line, $matches) > 0) {
                foreach ($matches[1] as $text) {
                    if (looksLikeProse($text)) {
                        $hits[] = ['file' => $path, 'line' => $number + 1, 'text' => trim($text)];
                    }
                }
            }
        }
    }

    return $hits;
}

it('wraps every user-facing string in a Blade view with __()', function (): void {
    $roots = [base_path('Modules'), base_path('resources/views')];
    $offenders = [];

    foreach ($roots as $root) {
        if (! File::isDirectory($root)) {
            continue;
        }

        foreach (File::allFiles($root) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            if (str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }

            foreach (hardcodedStrings($file->getPathname()) as $hit) {
                $offenders[] = sprintf(
                    '%s:%d  %s',
                    str_replace(base_path() . '/', '', $hit['file']),
                    $hit['line'],
                    $hit['text'],
                );
            }
        }
    }

    expect($offenders)->toBe([], sprintf(
        "%d hardcoded user-facing string(s). Wrap each in __() and translate it:\n  - %s",
        count($offenders),
        implode("\n  - ", array_slice($offenders, 0, 40)),
    ));
});
