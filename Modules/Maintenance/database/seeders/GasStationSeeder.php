<?php

namespace Modules\Maintenance\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Maintenance\App\Models\FuelBrand;
use Modules\Maintenance\App\Models\GasStation;

class GasStationSeeder extends Seeder
{
    use ReportsSeederStatistics;

    // Egyptian cities with sample bounding boxes (latitude/longitude)
    // [city_id, city_name_en, city_name_ar, state_id, lat_min, lat_max, lng_min, lng_max]
    protected array $egyptianCities = [
        [1, 'Cairo',     'القاهرة',    1, 29.95, 30.15, 31.20, 31.35],
        [2, 'Alexandria', 'الإسكندرية', 2, 31.10, 31.30, 29.85, 29.95],
        [3, 'Giza',      'الجيزة',     1, 29.95, 30.05, 31.10, 31.25],
        [4, 'Port Said', 'بورسعيد',    3, 31.22, 31.30, 32.27, 32.40],
        [5, 'Suez',      'السويس',     3, 29.95, 30.20, 32.50, 32.65],
        [6, 'Luxor',     'الأقصر',     4, 25.65, 25.75, 32.60, 32.70],
        [7, 'Aswan',     'أسوان',      4, 24.05, 24.15, 32.88, 32.98],
        [8, 'Mansoura',  'المنصورة',   5, 31.00, 31.08, 31.36, 31.41],
        [9, 'Tanta',     'طنطا',       5, 30.75, 30.85, 31.00, 31.10],
        [10, 'Zagazig',  'الزقازيق',   6, 30.55, 30.65, 31.48, 31.52],
        [11, 'Ismailia', 'الإسماعيلية', 7, 30.57, 30.61, 32.26, 32.32],
        [12, 'Fayoum',   'الفيوم',     8, 29.30, 29.37, 30.80, 30.85],
        [13, 'Damietta', 'دمياط',      9, 31.41, 31.44, 31.80, 31.82],
        [14, 'Minya',    'المنيا',     10, 28.05, 28.15, 30.73, 30.77],
        [15, 'Beni Suef', 'بني سويف',   11, 29.05, 29.10, 31.08, 31.12],
        [16, 'Qena',     'قنا',        12, 26.14, 26.18, 32.70, 32.73],
        [17, 'Sohag',    'سوهاج',      13, 26.55, 26.59, 31.70, 31.72],
        [18, 'Hurghada', 'الغردقة',    14, 27.22, 27.26, 33.80, 33.85],
        [19, 'Kafr El Sheikh', 'كفر الشيخ', 15, 31.10, 31.14, 30.95, 30.98],
        [20, 'Shibin El Kom', 'شبين الكوم', 16, 30.55, 30.59, 31.00, 31.04],
    ];

    protected array $en_station_titles = [
        'FuelMaster Station',
        'RoadStop Gas',
        'PetroFast',
        'Pharaoh Fuel Depot',
        'Nile Petrol',
        'Delta Pump Station',
        'QuickFill',
        'Desert Oasis Gas',
        'Green Energy Pump',
        'UrbanFuel Express',
    ];

    protected array $ar_station_titles = [
        'محطة وقود ماستر',
        'محطة توقف الطريق',
        'بتروفاست',
        'محطة وقود الفراعنة',
        'نيل بترول',
        'محطة دلتا',
        'تعبئة سريعة',
        'واحة الصحراء للوقود',
        'طاقة خضراء للوقود',
        'محطة وقود المدينة',
    ];

    protected array $address_stems_en = [
        'Street',
        'Avenue',
        'Road',
        'Boulevard',
        'Lane',
    ];

    protected array $address_stems_ar = [
        'شارع',
        'طريق',
        'ممر',
        'زقاق',
        'جادة',
    ];

    public function run()
    {
        // Delete translations first to avoid foreign key issues,
        // then gas stations. This mimics cascade delete.
        DB::table('gas_station_translations')->delete();
        DB::table('gas_stations')->delete();

        // Get all available fuel brand IDs
        $fuelBrandIds = FuelBrand::pluck('id')->toArray();

        // If no fuel brands exist, we can't create gas stations with fuel_brand_id
        if (empty($fuelBrandIds)) {
            throw new \Exception('No fuel brands found. Please run FuelBrandSeeder first.');
        }

        $totalToCreate = 77;

        for ($i = 0; $i < $totalToCreate; $i++) {
            // Rotate through cities for coverage
            $cityInfo = $this->egyptianCities[$i % count($this->egyptianCities)];
            [$cityId, $cityEn, $cityAr, $stateId, $latMin, $latMax, $lngMin, $lngMax] = $cityInfo;

            $latitude = $this->randomFloat($latMin, $latMax, 7); // 7 decimals as per cast
            $longitude = $this->randomFloat($lngMin, $lngMax, 7);

            // Randomly assign fuel types (can have both, one, or neither)
            $isPetrol = ($i % 3 === 0 || $i % 3 === 2); // petrol: 0, 2 (2/3 chance)
            $isGas = ($i % 3 === 1 || $i % 3 === 2); // gas: 1, 2 (2/3 chance)
            // This creates: petrol only, gas only, or both

            $status = $i % 4 !== 0; // scalar boolean as per casts
            $createdAt = now()->subDays(random_int(0, 100));
            $updatedAt = now();

            // Generate titles and address according to naming convention
            $enTitle = $this->en_station_titles[$i % count($this->en_station_titles)] . ' ' . ($i + 1);
            $arTitle = $this->ar_station_titles[$i % count($this->ar_station_titles)] . ' ' . ($i + 1);

            $streetNumber = rand(1, 300);
            $addressStemEn = $this->address_stems_en[array_rand($this->address_stems_en)];
            $address_en = "$streetNumber $addressStemEn, $cityEn, Egypt";

            // Randomly assign a fuel brand ID
            $fuelBrandId = $fuelBrandIds[array_rand($fuelBrandIds)];

            // Seed through the Eloquent model to respect fillables/casts
            $gasStation = GasStation::create([
                'is_petrol' => $isPetrol,
                'is_gas' => $isGas,
                'status' => $status,
                'fuel_brand_id' => $fuelBrandId,
                'state_id' => $stateId,
                'city_id' => $cityId,
                'address' => $address_en, // You may use $address_ar for Arabic UI
                'latitude' => $latitude,
                'longitude' => $longitude,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            // Insert translatable 'title' for both 'en' and 'ar' using the model relationship
            DB::table('gas_station_translations')->insert([
                [
                    'gas_station_id' => $gasStation->id,
                    'locale' => 'en',
                    'title' => $enTitle,
                ],
                [
                    'gas_station_id' => $gasStation->id,
                    'locale' => 'ar',
                    'title' => $arTitle,
                ],
            ]);
        }

        $this->seedStatistics('GasStationSeeder', [
            'Rows created this run' => $totalToCreate,
            'Rows in gas_stations' => GasStation::count(),
        ]);
    }

    private function randomFloat($min, $max, $decimals = 7)
    {
        $scale = pow(10, $decimals);

        return round($min + mt_rand() / mt_getrandmax() * ($max - $min), $decimals);
    }
}
