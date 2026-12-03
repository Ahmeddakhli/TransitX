<?php

declare(strict_types=1);

use App\\Console\\Commands\\ScanTranslations;
use App\\Models\\Language;
use App\\Models\\Translation;
use Illuminate\\Console\\OutputStyle;
use Illuminate\\Support\\Facades\\File;
use Symfony\\Component\\Console\\Input\\ArrayInput;
use Symfony\\Component\\Console\\Output\\BufferedOutput;

function scannerCommandForDirectory(string $directory): ScanTranslations
{
    $command = app(ScanTranslations::class);
    $property = new ReflectionProperty(ScanTranslations::class, 'scanDirectories');
    $property->setValue($command, [$directory]);

    return $command;
}

test('translation scanner extracts supported calls from PHP and Blade files without duplicates', function (): void {
    $directory = storage_path('framework/testing/translation-scan-' . str()->uuid());
    File::ensureDirectoryExists($directory);

    try {
        File::put($directory . '/sample.php', <<<'PHP'
            <?php
            __('Fresh key');
            __('Fresh key', ['name' => 'Ahmed']);
            @lang('Blade key');
            trans('Legacy key');
            __(':dynamic');
            __('$dynamic');
            PHP);
        File::put($directory . '/sample.blade.php', <<<'BLADE'
            {% trans "Twig key" %}
            {% lang 'Twig language key' %}
            BLADE);
        File::put($directory . '/ignored.js', "__('Must not be included');");

        $command = scannerCommandForDirectory($directory);
        $method = new ReflectionMethod(ScanTranslations::class, 'extractTranslationKeys');
        $keys = $method->invoke($command);

        expect($keys)->toContain('Fresh key', 'Blade key', 'Legacy key', 'Twig key', 'Twig language key')
            ->and($keys)->not->toContain('Must not be included')
            ->and(count($keys))->toBe(count(array_unique($keys)));
    } finally {
        File::deleteDirectory($directory);
    }
});

test('translation scanner validates keys and groups explicit prefixes separately from website defaults', function (): void {
    $command = scannerCommandForDirectory(storage_path('framework/testing'));
    $valid = new ReflectionMethod(ScanTranslations::class, 'isValidKey');
    $group = new ReflectionMethod(ScanTranslations::class, 'groupKeys');

    expect($valid->invoke($command, 'Valid phrase'))->toBeTrue()
        ->and($valid->invoke($command, ''))->toBeFalse()
        ->and($valid->invoke($command, '$runtime'))->toBeFalse()
        ->and($valid->invoke($command, ':placeholder'))->toBeFalse();

    $groups = $group->invoke($command, ['auth.failed', 'Simple website phrase']);

    expect($groups)->toHaveKey('auth')
        ->and($groups['auth'])->toBe(['failed'])
        ->and($groups)->toHaveKey('website')
        ->and($groups['website'])->toContain('Simple website phrase');
});

test('translation scanner dry-run reports missing languages without writing translations', function (): void {
    Language::query()->delete();

    $exit = Artisan::call('translation:scan', ['--lang' => 'en', '--dry-run' => true]);

    expect($exit)->toBe(1)
        ->and(Artisan::output())->toContain('No active languages found')
        ->and(Translation::query()->count())->toBe(0);
});

test('translation scanner imports missing English keys and leaves existing translations unchanged', function (): void {
    $language = Language::query()->create([
        'code' => 'en',
        'name' => 'English',
        'name_native' => 'English',
        'direction' => 'ltr',
        'is_active' => true,
        'is_default' => true,
        'sort_order' => 1,
    ]);

    Translation::query()->create([
        'language_id' => $language->id,
        'group' => 'website',
        'key' => 'Existing key',
        'value' => 'Existing value',
    ]);

    $directory = storage_path('framework/testing/translation-scan-' . str()->uuid());
    File::ensureDirectoryExists($directory);

    try {
        File::put($directory . '/scan.php', <<<'PHP'
            <?php
            __('Existing key');
            __('New scanner key');
            PHP);

        $command = scannerCommandForDirectory($directory);
        $command->setLaravel(app());
        $input = new ArrayInput(['--lang' => 'en'], $command->getDefinition());
        $output = new BufferedOutput();

        expect($command->run($input, $output))->toBe(0);

        expect(Translation::query()->where('language_id', $language->id)->where('group', 'website')->where('key', 'New scanner key')->value('value'))
            ->toBe('New scanner key')
            ->and(Translation::query()->where('language_id', $language->id)->where('key', 'Existing key')->count())
            ->toBe(1)
            ->and($output->fetch())->toContain('Added: 1', 'Already existed: 1');
    } finally {
        File::deleteDirectory($directory);
    }
});
