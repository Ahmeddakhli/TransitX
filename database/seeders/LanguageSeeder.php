<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    /**
     * Seed the default languages based on the existing lang/ directory.
     */
    public function run(): void
    {
        Language::factory()->createMany([
            [
                'code' => 'en',
                'name' => 'English',
                'name_native' => 'English',
                'direction' => 'ltr',
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 0,
            ],
            [
                'code' => 'ar',
                'name' => 'Arabic',
                'name_native' => 'العربية',
                'direction' => 'rtl',
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 1,
            ],
        ]);
    }
}
