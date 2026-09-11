<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Language;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Language>
 */
class LanguageFactory extends Factory
{
    protected $model = Language::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->languageCode(),
            'name' => fake()->unique()->country(),
            'name_native' => fake()->unique()->country(),
            'direction' => 'ltr',
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 0,
        ];
    }

    /**
     * Configure the English language.
     */
    public function english(): static
    {
        return $this->state(fn (array $attributes) => [
            'code' => 'en',
            'name' => 'English',
            'name_native' => 'English',
            'direction' => 'ltr',
            'is_default' => true,
        ]);
    }

    /**
     * Configure the Arabic language.
     */
    public function arabic(): static
    {
        return $this->state(fn (array $attributes) => [
            'code' => 'ar',
            'name' => 'Arabic',
            'name_native' => 'العربية',
            'direction' => 'rtl',
            'is_default' => false,
        ]);
    }
}
