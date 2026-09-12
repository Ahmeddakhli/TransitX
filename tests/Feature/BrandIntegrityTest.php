<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/**
 * Brand and page-title integrity.
 *
 * TransitX was built alongside BUS365 as read-only reference material, and
 * reference material leaks. Twelve Livewire page components carried a hardcoded
 * `#[Title]`; seven of them printed **"Bus365 - …"** into the browser tab, the
 * SEO title and every social share card. Nothing failed, because a page title
 * is not asserted anywhere and the translation parity test cannot see a PHP
 * attribute — an attribute argument must be a compile-time constant, so
 * `#[Title(__('...'))]` is not even legal syntax.
 *
 * Both halves of that are pinned here: the competitor's name must not ship, and
 * page titles must go through the translator.
 */

/**
 * @return list<string>
 */
function shippedSourceFiles(): array
{
    $roots = [base_path('app'), base_path('Modules'), base_path('resources'), base_path('config'), base_path('lang'), base_path('routes')];
    $files = [];

    foreach ($roots as $root) {
        if (! File::isDirectory($root)) {
            continue;
        }

        foreach (File::allFiles($root) as $file) {
            if (in_array($file->getExtension(), ['php', 'json', 'blade', 'js', 'ts', 'vue', 'css'], true)) {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}

/**
 * Source with every comment removed, so provenance notes citing the reference
 * product are not mistaken for shipped branding.
 */
function stripPhpComments(string $source): string
{
    $out = '';

    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $out .= is_array($token) ? $token[1] : $token;
    }

    return $out;
}

it('ships no BUS365 branding in anything a user can see', function (): void {
    // Comments citing BUS365 as the reference product are legitimate
    // provenance and are deliberately kept — they explain *why* a screen looks
    // the way it does. What must never ship is the name reaching a passenger,
    // so PHP comments are stripped before scanning and everything that
    // survives is code, string literals or markup.
    $offenders = [];

    foreach (shippedSourceFiles() as $path) {
        $source = (string) file_get_contents($path);

        if (str_ends_with($path, '.php')) {
            $source = stripPhpComments($source);
        }

        if (preg_match('/bus\s?365/i', $source) === 1) {
            $offenders[] = str_replace(base_path() . '/', '', $path);
        }
    }

    expect($offenders)->toBe([], sprintf(
        "BUS365 branding is present in %d shipped file(s):\n  - %s",
        count($offenders),
        implode("\n  - ", $offenders),
    ));
});

it('translates every Livewire page title', function (): void {
    // #[Title('...')] takes a compile-time constant and therefore can never be
    // translated. Livewire's View::title() macro runs per request, so titles
    // belong there: `return view(...)->title(__('...'))`.
    $offenders = [];

    foreach (File::allFiles(base_path('Modules')) as $file) {
        if ($file->getExtension() !== 'php' || ! str_contains($file->getPathname(), '/Livewire/')) {
            continue;
        }

        if (preg_match('/#\[Title\(/', (string) file_get_contents($file->getPathname())) === 1) {
            $offenders[] = str_replace(base_path() . '/', '', $file->getPathname());
        }
    }

    expect($offenders)->toBe([], sprintf(
        "%d component(s) use the untranslatable #[Title] attribute:\n  - %s",
        count($offenders),
        implode("\n  - ", $offenders),
    ));
});

it('gives every public page a translated title', function (): void {
    // A page with no title falls back to the bare app name, so every tab for
    // the whole public site reads "TransitX - TransitX".
    $missing = [];

    foreach (File::allFiles(base_path('Modules/Website/app/Livewire')) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        // Only full-page components; nested components inherit the page title.
        if (! str_contains($source, "#[Layout('website::layouts.public')]")
            && ! str_contains($source, "->layout('website::layouts.public'")) {
            continue;
        }

        if (! preg_match('/->title\(\s*__\(/', $source)
            && ! preg_match("/'title'\s*=>\s*__\(/", $source)
            && ! preg_match("/'title'\s*=>\s*\\\$title/", $source)) {
            $missing[] = str_replace(base_path() . '/', '', $file->getPathname());
        }
    }

    expect($missing)->toBe([], sprintf(
        "%d public page(s) have no translated title:\n  - %s",
        count($missing),
        implode("\n  - ", $missing),
    ));
});
