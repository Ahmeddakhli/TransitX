<?php

declare(strict_types=1);

use Modules\Geography\Database\Seeders\GeographyDatabaseSeeder;
use Modules\Geography\Models\Station;

// StationSeeder keyed seven entries by governorate ("Monufia", "Red Sea", …)
// instead of city, found no such city and skipped them with a warning.
it('creates every station the seeder declares', function (): void {
    $this->seed(GeographyDatabaseSeeder::class);

    $seederSource = (string) file_get_contents(
        dirname(__DIR__, 2).'/database/seeders/StationSeeder.php',
    );
    preg_match_all("/'code' => '([A-Z0-9-]+)'/", $seederSource, $matches);

    expect($matches[1])->not->toBeEmpty()
        ->and(Station::query()->pluck('code')->sort()->values()->all())
        ->toBe(collect($matches[1])->sort()->values()->all());
});
