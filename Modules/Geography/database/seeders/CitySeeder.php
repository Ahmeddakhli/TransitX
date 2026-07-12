<?php

declare(strict_types=1);

namespace Modules\Geography\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Governorate;

final class CitySeeder extends Seeder
{
    /**
     * Major cities per governorate with coordinates.
     * Focused on transportation hubs relevant to intercity bus operations.
     *
     * @var array<string, array<int, array{name: string, name_ar: string, lat: float, lng: float, sort_order: int}>>
     */
    private const CITIES = [
        'Cairo' => [
            ['name' => 'Cairo',                'name_ar' => 'القاهرة',           'lat' => 30.0444, 'lng' => 31.2357, 'sort_order' => 1],
            ['name' => 'Giza',                 'name_ar' => 'الجيزة',            'lat' => 29.9773, 'lng' => 31.1325, 'sort_order' => 2],
            ['name' => 'Heliopolis',           'name_ar' => 'مصر الجديدة',       'lat' => 30.0870, 'lng' => 31.3270, 'sort_order' => 3],
            ['name' => 'Nasr City',            'name_ar' => 'مدينة نصر',         'lat' => 30.0570, 'lng' => 31.3380, 'sort_order' => 4],
            ['name' => 'Shubra',               'name_ar' => 'شبرا',             'lat' => 30.0720, 'lng' => 31.2440, 'sort_order' => 5],
            ['name' => 'Maadi',                'name_ar' => 'المعادي',           'lat' => 29.9602, 'lng' => 31.2572, 'sort_order' => 6],
            ['name' => '6th of October City',  'name_ar' => 'مدينة 6 أكتوبر',   'lat' => 29.9726, 'lng' => 31.0158, 'sort_order' => 7],
            ['name' => 'New Cairo',            'name_ar' => 'القاهرة الجديدة',   'lat' => 30.0289, 'lng' => 31.4699, 'sort_order' => 8],
        ],
        'Alexandria' => [
            ['name' => 'Alexandria',           'name_ar' => 'الإسكندرية',        'lat' => 31.2001, 'lng' => 29.9187, 'sort_order' => 1],
            ['name' => 'El Amreya',            'name_ar' => 'العامرية',          'lat' => 31.2530, 'lng' => 29.9530, 'sort_order' => 2],
            ['name' => 'Borg El Arab',         'name_ar' => 'برج العرب',         'lat' => 30.8576, 'lng' => 29.5848, 'sort_order' => 3],
        ],
        'Giza' => [
            ['name' => 'Giza',                 'name_ar' => 'الجيزة',            'lat' => 29.9773, 'lng' => 31.1325, 'sort_order' => 1],
            ['name' => '6th of October City',  'name_ar' => 'مدينة 6 أكتوبر',   'lat' => 29.9726, 'lng' => 31.0158, 'sort_order' => 2],
            ['name' => 'El Hawamdeya',         'name_ar' => 'الحوامدية',         'lat' => 29.9000, 'lng' => 31.1330, 'sort_order' => 3],
        ],
        'Qalyubia' => [
            ['name' => 'Banha',                'name_ar' => 'بنها',              'lat' => 30.4590, 'lng' => 31.1840, 'sort_order' => 1],
            ['name' => 'Shibin El Kom',        'name_ar' => 'شبين الكوم',        'lat' => 30.5573, 'lng' => 31.0118, 'sort_order' => 2],
            ['name' => 'Qalyub',               'name_ar' => 'قليوب',             'lat' => 30.2120, 'lng' => 31.2100, 'sort_order' => 3],
        ],
        'Sharqia' => [
            ['name' => 'Zagazig',              'name_ar' => 'الزقازيق',          'lat' => 30.5877, 'lng' => 31.5020, 'sort_order' => 1],
            ['name' => '10th of Ramadan City', 'name_ar' => 'مدينة العاشر من رمضان', 'lat' => 30.3060, 'lng' => 31.7430, 'sort_order' => 2],
            ['name' => 'Bilbeis',              'name_ar' => 'بلبيس',             'lat' => 30.4200, 'lng' => 31.5600, 'sort_order' => 3],
        ],
        'Monufia' => [
            ['name' => 'Shibin El Kom',        'name_ar' => 'شبين الكوم',        'lat' => 30.5573, 'lng' => 31.0118, 'sort_order' => 1],
            ['name' => 'Menouf',               'name_ar' => 'منوف',              'lat' => 30.4580, 'lng' => 30.9340, 'sort_order' => 2],
        ],
        'Beheira' => [
            ['name' => 'Damanhur',             'name_ar' => 'دمنهور',            'lat' => 31.0360, 'lng' => 30.4690, 'sort_order' => 1],
            ['name' => 'Rashid',               'name_ar' => 'رشيد',              'lat' => 31.3940, 'lng' => 30.4170, 'sort_order' => 2],
            ['name' => 'El Mahalla El Kubra',  'name_ar' => 'المحلة الكبرى',     'lat' => 30.9640, 'lng' => 31.1640, 'sort_order' => 3],
        ],
        'Kafr El Sheikh' => [
            ['name' => 'Kafr El Sheikh',       'name_ar' => 'كفر الشيخ',         'lat' => 31.1080, 'lng' => 30.9430, 'sort_order' => 1],
            ['name' => 'Desouk',               'name_ar' => 'دسوق',              'lat' => 31.0180, 'lng' => 30.6440, 'sort_order' => 2],
        ],
        'Damietta' => [
            ['name' => 'Damietta',             'name_ar' => 'دمياط',             'lat' => 31.4175, 'lng' => 31.8144, 'sort_order' => 1],
            ['name' => 'New Damietta',         'name_ar' => 'دمياط الجديدة',      'lat' => 31.3830, 'lng' => 31.8200, 'sort_order' => 2],
        ],
        'Port Said' => [
            ['name' => 'Port Said',            'name_ar' => 'بورسعيد',           'lat' => 31.2653, 'lng' => 32.3019, 'sort_order' => 1],
        ],
        'Suez' => [
            ['name' => 'Suez',                 'name_ar' => 'السويس',            'lat' => 29.9668, 'lng' => 32.5498, 'sort_order' => 1],
        ],
        'North Sinai' => [
            ['name' => 'Arish',                'name_ar' => 'العريش',            'lat' => 31.1319, 'lng' => 33.7983, 'sort_order' => 1],
        ],
        'South Sinai' => [
            ['name' => 'El Tor',               'name_ar' => 'الطور',             'lat' => 28.2392, 'lng' => 33.6227, 'sort_order' => 1],
            ['name' => 'Sharm El Sheikh',      'name_ar' => 'شرم الشيخ',         'lat' => 27.8517, 'lng' => 34.3090, 'sort_order' => 2],
            ['name' => 'Dahab',                'name_ar' => 'دهب',               'lat' => 28.5000, 'lng' => 34.5167, 'sort_order' => 3],
        ],
        'Beni Suef' => [
            ['name' => 'Beni Suef',            'name_ar' => 'بني سويف',          'lat' => 29.0729, 'lng' => 31.0982, 'sort_order' => 1],
            ['name' => 'Nasser City',          'name_ar' => 'مدينة ناصر',         'lat' => 28.9667, 'lng' => 30.9167, 'sort_order' => 2],
        ],
        'Fayoum' => [
            ['name' => 'Fayoum',               'name_ar' => 'الفيوم',            'lat' => 29.3100, 'lng' => 30.8418, 'sort_order' => 1],
            ['name' => 'Tamiya',               'name_ar' => 'طامية',             'lat' => 29.4667, 'lng' => 30.9500, 'sort_order' => 2],
        ],
        'Minya' => [
            ['name' => 'Minya',                'name_ar' => 'المنيا',            'lat' => 28.1099, 'lng' => 30.7503, 'sort_order' => 1],
            ['name' => 'Mallawi',              'name_ar' => 'ملوي',              'lat' => 27.7333, 'lng' => 30.8333, 'sort_order' => 2],
            ['name' => 'Beni Mazar',           'name_ar' => 'بني مزار',          'lat' => 28.5000, 'lng' => 30.8333, 'sort_order' => 3],
        ],
        'Asyut' => [
            ['name' => 'Asyut',                'name_ar' => 'أسيوط',            'lat' => 27.1809, 'lng' => 31.1837, 'sort_order' => 1],
            ['name' => 'El Badari',            'name_ar' => 'البداري',           'lat' => 26.9833, 'lng' => 31.4167, 'sort_order' => 2],
        ],
        'Sohag' => [
            ['name' => 'Sohag',                'name_ar' => 'سوهاج',            'lat' => 26.5560, 'lng' => 31.6949, 'sort_order' => 1],
            ['name' => 'Akhmim',               'name_ar' => 'أخميم',            'lat' => 26.5625, 'lng' => 31.7444, 'sort_order' => 2],
        ],
        'Qena' => [
            ['name' => 'Qena',                 'name_ar' => 'قنا',              'lat' => 26.1551, 'lng' => 32.7269, 'sort_order' => 1],
            ['name' => 'Luxor',                'name_ar' => 'الأقصر',            'lat' => 25.6872, 'lng' => 32.6396, 'sort_order' => 2],
        ],
        'Luxor' => [
            ['name' => 'Luxor',                'name_ar' => 'الأقصر',            'lat' => 25.6872, 'lng' => 32.6396, 'sort_order' => 1],
        ],
        'Aswan' => [
            ['name' => 'Aswan',                'name_ar' => 'أسوان',            'lat' => 24.0889, 'lng' => 32.8998, 'sort_order' => 1],
            ['name' => 'Kom Ombo',             'name_ar' => 'كوم أمبو',          'lat' => 24.4764, 'lng' => 32.9510, 'sort_order' => 2],
        ],
        'Red Sea' => [
            ['name' => 'Hurghada',             'name_ar' => 'الغردقة',           'lat' => 27.2579, 'lng' => 33.8116, 'sort_order' => 1],
            ['name' => 'Safaga',               'name_ar' => 'سفاجا',            'lat' => 26.7490, 'lng' => 33.9380, 'sort_order' => 2],
            ['name' => 'Marsa Alam',           'name_ar' => 'مرسى علم',          'lat' => 25.5590, 'lng' => 34.5840, 'sort_order' => 3],
        ],
        'New Valley' => [
            ['name' => 'Kharga',               'name_ar' => 'الخارجة',           'lat' => 25.4390, 'lng' => 30.5489, 'sort_order' => 1],
            ['name' => 'Dakhla',               'name_ar' => 'الداخلة',           'lat' => 25.6872, 'lng' => 29.0030, 'sort_order' => 2],
        ],
        'Matruh' => [
            ['name' => 'Marsa Matruh',         'name_ar' => 'مرسى مطروح',        'lat' => 31.3543, 'lng' => 27.2453, 'sort_order' => 1],
            ['name' => 'El Alamein',           'name_ar' => 'العلمين',           'lat' => 30.8340, 'lng' => 28.9550, 'sort_order' => 2],
        ],
        'Ismailia' => [
            ['name' => 'Ismailia',             'name_ar' => 'الإسماعيلية',       'lat' => 30.5965, 'lng' => 32.2715, 'sort_order' => 1],
            ['name' => 'Qantara',              'name_ar' => 'القنترة',           'lat' => 30.8500, 'lng' => 32.3000, 'sort_order' => 2],
        ],
        'Gharbia' => [
            ['name' => 'Tanta',                'name_ar' => 'طنطا',              'lat' => 30.7865, 'lng' => 31.0004, 'sort_order' => 1],
            ['name' => 'El Mahalla El Kubra',  'name_ar' => 'المحلة الكبرى',     'lat' => 30.9640, 'lng' => 31.1640, 'sort_order' => 2],
            ['name' => 'Kafr El Zayat',        'name_ar' => 'كفر الزيات',        'lat' => 30.8260, 'lng' => 30.8160, 'sort_order' => 3],
        ],
        'Dakahlia' => [
            ['name' => 'Mansoura',             'name_ar' => 'المنصورة',          'lat' => 31.0409, 'lng' => 31.3785, 'sort_order' => 1],
            ['name' => 'Mit Ghamr',            'name_ar' => 'ميت غمر',           'lat' => 30.7200, 'lng' => 31.3100, 'sort_order' => 2],
            ['name' => 'Talkha',               'name_ar' => 'طلخا',             'lat' => 31.0500, 'lng' => 31.3700, 'sort_order' => 3],
            ['name' => 'Dikirnis',             'name_ar' => 'دكرس',             'lat' => 31.0800, 'lng' => 31.5900, 'sort_order' => 4],
        ],
    ];

    public function run(): void
    {
        foreach (self::CITIES as $governorateName => $cities) {
            $governorate = Governorate::where('name', $governorateName)->first();

            if (! $governorate) {
                $this->command->warn("  ⚠ Governorate '{$governorateName}' not found — skipping its cities.");

                continue;
            }

            foreach ($cities as $city) {
                City::updateOrCreate(
                    ['governorate_id' => $governorate->id, 'name' => $city['name']],
                    [
                        'name_ar'    => $city['name_ar'],
                        'latitude'   => $city['lat'],
                        'longitude'  => $city['lng'],
                        'is_active'  => true,
                        'sort_order' => $city['sort_order'],
                    ],
                );
            }
        }
    }
}
