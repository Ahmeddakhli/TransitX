<?php

declare(strict_types=1);

namespace Modules\Geography\Database\Seeders;

use Illuminate\Database\Seeder;

class GeographyDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            CountrySeeder::class,
            GovernorateSeeder::class,
            CitySeeder::class,
            StationSeeder::class,
        ]);
    }
}
