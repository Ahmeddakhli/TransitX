<?php

declare(strict_types=1);

namespace Modules\Geography\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Station;

final class StationSeeder extends Seeder
{
    /**
     * Major bus terminals and hubs across Egypt.
     * Focused on intercity bus operations — the primary use case.
     *
     * @var array<string, array<int, array{name: string, name_ar: string, code: string, type: string, address: string|null, lat: float, lng: float, sort_order: int}>>
     */
    private const STATIONS = [
        'Cairo' => [
            ['name' => 'Turgoman Station',          'name_ar' => 'محطة الترجمان',              'code' => 'CAI-TUR', 'type' => 'terminal', 'address' => 'Bab El Louk, Cairo',               'lat' => 30.0520, 'lng' => 31.2380, 'sort_order' => 1],
            ['name' => 'Ramses Station',            'name_ar' => 'محطة رمسيس',                 'code' => 'CAI-RAM', 'type' => 'terminal', 'address' => 'Ramses Square, Cairo',              'lat' => 30.0622, 'lng' => 31.2468, 'sort_order' => 2],
            ['name' => 'Madinat Nasr Station',      'name_ar' => 'محطة مدينة نصر',             'code' => 'CAI-NAS', 'type' => 'hub',     'address' => 'Nasr City, Cairo',                 'lat' => 30.0570, 'lng' => 31.3380, 'sort_order' => 3],
            ['name' => 'Sheraton Station',          'name_ar' => 'محطة شيراتون',               'code' => 'CAI-SHE', 'type' => 'hub',     'address' => 'Sheraton Heliopolis, Cairo',        'lat' => 30.1000, 'lng' => 31.3400, 'sort_order' => 4],
            ['name' => 'October Station',           'name_ar' => 'محطة 6 أكتوبر',             'code' => 'CAI-OCT', 'type' => 'terminal', 'address' => '6th of October City',              'lat' => 29.9726, 'lng' => 31.0158, 'sort_order' => 5],
        ],
        'Alexandria' => [
            ['name' => 'El Mahatta El Kubra',      'name_ar' => 'محطة المحطة الكبرى',         'code' => 'ALX-KUB', 'type' => 'terminal', 'address' => 'Al Manshia, Alexandria',            'lat' => 31.2015, 'lng' => 29.9030, 'sort_order' => 1],
            ['name' => 'Sidi Gaber Station',        'name_ar' => 'محطة سيدي جابر',             'code' => 'ALX-SGD', 'type' => 'terminal', 'address' => 'Sidi Gaber, Alexandria',            'lat' => 31.2117, 'lng' => 29.9449, 'sort_order' => 2],
        ],
        'Giza' => [
            ['name' => 'Giza Station',              'name_ar' => 'محطة الجيزة',                 'code' => 'GIZ-STA', 'type' => 'terminal', 'address' => 'Giza Square, Giza',                'lat' => 29.9773, 'lng' => 31.1325, 'sort_order' => 1],
            ['name' => 'October Terminal',          'name_ar' => '_TERMINAL أكتوبر',            'code' => 'GIZ-OCT', 'type' => 'terminal', 'address' => '6th of October City, Giza',         'lat' => 29.9726, 'lng' => 31.0158, 'sort_order' => 2],
        ],
        'Shibin El Kom' => [
            ['name' => 'Shibin El Kom Station',     'name_ar' => 'محطة شبين الكوم',             'code' => 'MNK-STA', 'type' => 'terminal', 'address' => 'Shibin El Kom, Monufia',           'lat' => 30.5573, 'lng' => 31.0118, 'sort_order' => 1],
        ],
        'Zagazig' => [
            ['name' => 'Zagazig Station',           'name_ar' => 'محطة الزقازيق',               'code' => 'ZAG-STA', 'type' => 'terminal', 'address' => 'Zagazig, Sharqia',                 'lat' => 30.5877, 'lng' => 31.5020, 'sort_order' => 1],
        ],
        'Tanta' => [
            ['name' => 'Tanta Station',             'name_ar' => 'محطة طنطا',                   'code' => 'TAN-STA', 'type' => 'terminal', 'address' => 'Tanta, Gharbia',                   'lat' => 30.7865, 'lng' => 31.0004, 'sort_order' => 1],
        ],
        'Mansoura' => [
            ['name' => 'Mansoura Station',          'name_ar' => 'محطة المنصورة',               'code' => 'MAN-STA', 'type' => 'terminal', 'address' => 'Mansoura, Dakahlia',               'lat' => 31.0409, 'lng' => 31.3785, 'sort_order' => 1],
        ],
        'Damanhur' => [
            ['name' => 'Damanhur Station',          'name_ar' => 'محطة دمنهور',                 'code' => 'DAM-STA', 'type' => 'terminal', 'address' => 'Damanhur, Beheira',                'lat' => 31.0360, 'lng' => 30.4690, 'sort_order' => 1],
        ],
        'Banha' => [
            ['name' => 'Banha Station',             'name_ar' => 'محطة بنها',                   'code' => 'BAN-STA', 'type' => 'terminal', 'address' => 'Banha, Qalyubia',                  'lat' => 30.4590, 'lng' => 31.1840, 'sort_order' => 1],
        ],
        'Beni Suef' => [
            ['name' => 'Beni Suef Station',         'name_ar' => 'محطة بني سويف',              'code' => 'BSF-STA', 'type' => 'terminal', 'address' => 'Beni Suef, Beni Suef',             'lat' => 29.0729, 'lng' => 31.0982, 'sort_order' => 1],
        ],
        'Fayoum' => [
            ['name' => 'Fayoum Station',            'name_ar' => 'محطة الفيوم',                 'code' => 'FAY-STA', 'type' => 'terminal', 'address' => 'Fayoum, Fayoum',                   'lat' => 29.3100, 'lng' => 30.7503, 'sort_order' => 1],
        ],
        'Minya' => [
            ['name' => 'Minya Station',             'name_ar' => 'محطة المنيا',                 'code' => 'MIN-STA', 'type' => 'terminal', 'address' => 'Minya, Minya',                     'lat' => 28.1099, 'lng' => 30.7503, 'sort_order' => 1],
        ],
        'Asyut' => [
            ['name' => 'Asyut Station',             'name_ar' => 'محطة أسيوط',                 'code' => 'ASY-STA', 'type' => 'terminal', 'address' => 'Asyut, Asyut',                     'lat' => 27.1809, 'lng' => 31.1837, 'sort_order' => 1],
        ],
        'Sohag' => [
            ['name' => 'Sohag Station',             'name_ar' => 'محطة سوهاج',                 'code' => 'SOH-STA', 'type' => 'terminal', 'address' => 'Sohag, Sohag',                     'lat' => 26.5560, 'lng' => 31.6949, 'sort_order' => 1],
        ],
        'Qena' => [
            ['name' => 'Qena Station',              'name_ar' => 'محطة قنا',                   'code' => 'QEN-STA', 'type' => 'terminal', 'address' => 'Qena, Qena',                       'lat' => 26.1551, 'lng' => 32.7269, 'sort_order' => 1],
        ],
        'Luxor' => [
            ['name' => 'Luxor Station',             'name_ar' => 'محطة الأقصر',                 'code' => 'LUX-STA', 'type' => 'terminal', 'address' => 'Luxor, Luxor',                     'lat' => 25.6872, 'lng' => 32.6396, 'sort_order' => 1],
        ],
        'Aswan' => [
            ['name' => 'Aswan Station',             'name_ar' => 'محطة أسوان',                 'code' => 'ASW-STA', 'type' => 'terminal', 'address' => 'Aswan, Aswan',                     'lat' => 24.0889, 'lng' => 32.8998, 'sort_order' => 1],
        ],
        'Ismailia' => [
            ['name' => 'Ismailia Station',          'name_ar' => 'محطة الإسماعيلية',            'code' => 'ISM-STA', 'type' => 'terminal', 'address' => 'Ismailia, Ismailia',               'lat' => 30.5965, 'lng' => 32.2715, 'sort_order' => 1],
        ],
        'Suez' => [
            ['name' => 'Suez Station',              'name_ar' => 'محطة السويس',                 'code' => 'SUZ-STA', 'type' => 'terminal', 'address' => 'Suez, Suez',                       'lat' => 29.9668, 'lng' => 32.5498, 'sort_order' => 1],
        ],
        'Port Said' => [
            ['name' => 'Port Said Station',         'name_ar' => 'محطة بورسعيد',               'code' => 'PSD-STA', 'type' => 'terminal', 'address' => 'Port Said, Port Said',             'lat' => 31.2653, 'lng' => 32.3019, 'sort_order' => 1],
        ],
        'Damietta' => [
            ['name' => 'Damietta Station',          'name_ar' => 'محطة دمياط',                 'code' => 'DMT-STA', 'type' => 'terminal', 'address' => 'Damietta, Damietta',               'lat' => 31.4175, 'lng' => 31.8144, 'sort_order' => 1],
        ],
        'Kafr El Sheikh' => [
            ['name' => 'Kafr El Sheikh Station',    'name_ar' => 'محطة كفر الشيخ',             'code' => 'KFS-STA', 'type' => 'terminal', 'address' => 'Kafr El Sheikh, Kafr El Sheikh',   'lat' => 31.1080, 'lng' => 30.9430, 'sort_order' => 1],
        ],
        'Hurghada' => [
            ['name' => 'Hurghada Station',          'name_ar' => 'محطة الغردقة',               'code' => 'HRG-STA', 'type' => 'terminal', 'address' => 'Hurghada, Red Sea',                'lat' => 27.2579, 'lng' => 33.8116, 'sort_order' => 1],
        ],
    ];

    public function run(): void
    {
        foreach (self::STATIONS as $cityName => $stations) {
            $city = City::where('name', $cityName)->first();

            if (! $city) {
                $this->command->warn("  ⚠ City '{$cityName}' not found — skipping its stations.");

                continue;
            }

            foreach ($stations as $station) {
                Station::updateOrCreate(
                    ['code' => $station['code']],
                    [
                        'city_id'    => $city->id,
                        'name'       => $station['name'],
                        'name_ar'    => $station['name_ar'],
                        'type'       => $station['type'],
                        'address'    => $station['address'],
                        'latitude'   => $station['lat'],
                        'longitude'  => $station['lng'],
                        'is_active'  => true,
                        'sort_order' => $station['sort_order'],
                    ],
                );
            }
        }
    }
}
