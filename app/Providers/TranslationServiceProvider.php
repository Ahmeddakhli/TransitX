<?php

declare(strict_types=1);

namespace App\Providers;

use App\Translation\DatabaseFileLoader;
use Illuminate\Support\ServiceProvider;

class TranslationServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->replaceTranslationLoader();
    }

    /**
     * Replace the default file-based translation loader with one that
     * also checks the database for overrides.
     *
     * This avoids the "addLines" problem where pre-populating the loaded
     * array prevents file-based translations from being loaded.
     */
    protected function replaceTranslationLoader(): void
    {
        try {
            $translator = app('translator');
            $currentLoader = $translator->getLoader();

            // Avoid double-wrapping
            if ($currentLoader instanceof DatabaseFileLoader) {
                return;
            }

            // Create a new loader that merges file + database translations.
            // Reuse the current loader's search paths so framework/vendor
            // language directories keep working.
            $currentPaths = $this->readLoaderProperty($currentLoader, 'paths');

            $newLoader = new DatabaseFileLoader(
                app('files'),
                $currentPaths ?? app('path.lang')
            );

            // Carry over namespace hints and JSON paths that packages
            // (Filament, modules, etc.) already registered on the old loader.
            // Without this, every "namespace::" translation key would fall
            // back to its raw key string.
            foreach (($this->readLoaderProperty($currentLoader, 'hints') ?? []) as $namespace => $hint) {
                $newLoader->addNamespace($namespace, $hint);
            }

            foreach (($this->readLoaderProperty($currentLoader, 'jsonPaths') ?? []) as $jsonPath) {
                $newLoader->addJsonPath($jsonPath);
            }

            // Translator has no public setLoader(); swap the protected loader
            // property in place so the existing instance keeps its loaded state.
            $loaderProperty = new \ReflectionProperty($translator, 'loader');
            $loaderProperty->setValue($translator, $newLoader);
        } catch (\Exception $e) {
            // Tables might not exist yet (before migrations are run).
            // Silently ignore so the application can still boot.
        }
    }

    /**
     * Read a protected property from a translation loader instance.
     */
    protected function readLoaderProperty(object $loader, string $property): mixed
    {
        $reflection = new \ReflectionProperty($loader, $property);

        return $reflection->getValue($loader);
    }
}
