<?php

declare(strict_types=1);

namespace Modules\Geography\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Geography\Models\Country;

final class CountrySeeder extends Seeder
{
    public function run(): void
    {
        Country::updateOrCreate(
            ['iso2' => 'EG'],
            [
                'name'       => 'Egypt',
                'name_ar'    => 'مصر',
                'iso2'       => 'EG',
                'iso3'       => 'EGY',
                'phone_code' => '+20',
                'is_active'  => true,
                'sort_order' => 1,
            ],
        );
    }
}
