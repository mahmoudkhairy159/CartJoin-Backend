<?php

namespace Modules\Vehicle\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Area\App\Models\Country;
use Modules\Driver\App\Models\Driver;
use Modules\Vehicle\App\Enums\FuelTypeEnum;
use Modules\Vehicle\App\Enums\GearBoxEnum;
use Modules\Vehicle\App\Enums\VehicleBodyTypeEnum;
use Modules\Vehicle\App\Enums\VehicleStatusEnum;
use Modules\Vehicle\App\Models\Vehicle;
use Modules\Vehicle\App\Models\VehicleBrand;
use Modules\Vehicle\App\Models\VehicleModel;
use Modules\Vehicle\App\Models\VehicleModelType;

class VehicleSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /** Share of fleet assigned to group transport (microbus, minibus, bus, van) vs passenger cars — matches Egyptian charter market mix. */
    private const GROUP_TRANSPORT_FLEET_SHARE_PERCENT = 80;

    /** Extra vehicles with no default driver (company pool / spare fleet). */
    private const ADDITIONAL_POOL_VEHICLES = 35;

    /**
     * Run the database seeds.
     */
    public function run()
    {
        $this->call([
            SpecialOptionSeeder::class,
        ]);

        $chinaCountryId = Country::where('code', 'CN')->value('id') ?? 65;

        // Catalog skewed ~80% toward group transport (school trips, staff shuttles, tourism coaches).
        // Remaining models reflect common Egyptian executive / airport / urban sedans and SUVs.
        $brands = [
            // —— Group transport (core fleet) ——
            [
                'slug' => 'toyota',
                'models' => [
                    'Hiace' => [
                        'types' => [
                            ['en' => 'Commuter 14-seat', 'ar' => 'كوميوتر 14 راكب', 'description_en' => 'Standard roof 12–14 passengers, common for shuttles', 'description_ar' => 'سقف عادي 12–14 راكب، شائع للنقل المؤسسي'],
                            ['en' => 'Commuter High Roof', 'ar' => 'كوميوتر سقف مرتفع', 'description_en' => 'High roof for luggage and standing entry', 'description_ar' => 'سقف مرتفع لسهولة الصعود والأمتعة'],
                            ['en' => 'Super GL', 'ar' => 'سوبر جي إل', 'description_en' => 'Premium trim with better seats for tourism', 'description_ar' => 'تجهيز أعلى لمقاعد سياحية'],
                            ['en' => 'Diesel Panel Van', 'ar' => 'فان بضائع ديزل', 'description_en' => 'Cargo-oriented variant (charter luggage support)', 'description_ar' => 'نسخة بضائع لدعم الأمتعة'],
                        ],
                    ],
                    'Coaster' => [
                        'types' => [
                            ['en' => '23-seat', 'ar' => '23 مقعد', 'description_en' => 'Mid-size coaster for city tours', 'description_ar' => 'كوستر متوسط للجولات داخل المدينة'],
                            ['en' => '26-seat', 'ar' => '26 مقعد', 'description_en' => 'Extended wheelbase higher capacity', 'description_ar' => 'قاعدة أطول وسعة أعلى'],
                            ['en' => '30-seat', 'ar' => '30 مقعد', 'description_en' => 'Full-size coaster for school and corporate', 'description_ar' => 'كوستر كامل للمدارس والشركات'],
                        ],
                    ],
                    'Corolla' => [
                        'types' => [
                            ['en' => 'XLI', 'ar' => 'إكس إل آي', 'description_en' => 'Popular fleet sedan for small groups / escort', 'description_ar' => 'سيدان أسطولي شائع للمجموعات الصغيرة'],
                            ['en' => 'GLI', 'ar' => 'جي إل آي', 'description_en' => 'Automatic option for executive transfer', 'description_ar' => 'أوتوماتيك لنقل تنفيذي'],
                        ],
                    ],
                    'Camry' => [
                        'types' => [
                            ['en' => 'GLX', 'ar' => 'جي إل إكس', 'description_en' => 'Premium sedan for VIP airport runs', 'description_ar' => 'سيدان فاخر لمطار وضيوف'],
                        ],
                    ],
                    'Yaris' => [
                        'types' => [
                            ['en' => 'Hatchback', 'ar' => 'هاتشباك', 'description_en' => 'Compact hatch for city hops and light shuttle', 'description_ar' => 'هاتشباك مدمج للمدينة والنقل الخفيف'],
                            ['en' => '1.5 Premium', 'ar' => '1.5 بريميوم', 'description_en' => 'Higher trim for rental and corporate pools', 'description_ar' => 'تجهيز أعلى لتأجير وأساطيل'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Toyota', 'description' => 'Dominant in Egyptian group transport (Hiace, Coaster) and executive sedans'],
                'ar' => ['title' => 'تويوتا', 'description' => 'الأكثر انتشاراً في نقل المجموعات بمصر (هايس، كوستر) والسيدان التنفيذي'],
                'country_id' => 110,
            ],
            [
                'slug' => 'mercedes-benz',
                'models' => [
                    'Sprinter' => [
                        'types' => [
                            ['en' => '314 CDI 16-seat', 'ar' => '314 ديزل 16 مقعد', 'description_en' => 'Standard tourism and hotel shuttle', 'description_ar' => 'سياحة وفنادق ونقل موظفين'],
                            ['en' => '316 CDI 19-seat', 'ar' => '316 ديزل 19 مقعد', 'description_en' => 'Higher roof, common on airport routes', 'description_ar' => 'سقف أعلى، شائع على خطوط المطار'],
                            ['en' => 'VIP 14-seat', 'ar' => 'في آي بي 14 مقعد', 'description_en' => 'Reclining seats for long-distance charter', 'description_ar' => 'مقاعد مفصلية للرحلات الطويلة'],
                        ],
                    ],
                    'Vito' => [
                        'types' => [
                            ['en' => 'Tourer 8-seat', 'ar' => 'تورير 8 مقاعد', 'description_en' => 'Compact group van for hotels', 'description_ar' => 'فان مجموعات صغيرة للفنادق'],
                            ['en' => 'Mixto Crew', 'ar' => 'ميكستو', 'description_en' => 'Crew and light cargo mix', 'description_ar' => 'ركاب وأمتعة خفيفة'],
                        ],
                    ],
                    'Tourismo' => [
                        'types' => [
                            ['en' => 'RHD 49-seat', 'ar' => '49 مقعد', 'description_en' => 'Full coach for intercity and Nile tourism', 'description_ar' => 'أتوبيس سياحي بين المدن والنيل'],
                            ['en' => 'RHD 53-seat', 'ar' => '53 مقعد', 'description_en' => 'High-capacity coach, school trips', 'description_ar' => 'سعة عالية، رحلات مدارس'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Mercedes-Benz', 'description' => 'Sprinter and coaches widely used for premium group transport in Egypt'],
                'ar' => ['title' => 'مرسيدس بنز', 'description' => 'سبرينتر وأتوبيسات شائعة للنقل الجماعي الراقي في مصر'],
                'country_id' => 83,
            ],
            [
                'slug' => 'hyundai',
                'models' => [
                    'H1' => [
                        'types' => [
                            ['en' => '12-seat', 'ar' => '12 مقعد', 'description_en' => 'Storia-style van, very common Egyptian microbus', 'description_ar' => 'فان شائع جداً كنقل جماعي'],
                            ['en' => '9-seat Cargo Mix', 'ar' => '9 مقاعد بضائع', 'description_en' => 'Mixed passenger and luggage', 'description_ar' => 'ركاب مع أمتعة'],
                        ],
                    ],
                    'H350' => [
                        'types' => [
                            ['en' => '16-seat', 'ar' => '16 مقعد', 'description_en' => 'Large van for corporate shuttles', 'description_ar' => 'فان كبير لنقل موظفين'],
                            ['en' => 'Cargo Van', 'ar' => 'فان بضائع', 'description_en' => 'Support vehicle for tour operators', 'description_ar' => 'مركبة دعم لمكاتب السياحة'],
                        ],
                    ],
                    'County' => [
                        'types' => [
                            ['en' => '29-seat', 'ar' => '29 مقعد', 'description_en' => 'Midibus for schools and factories', 'description_ar' => 'ميدي باص للمدارس والمصانع'],
                        ],
                    ],
                    'Elantra' => [
                        'types' => [
                            ['en' => 'GLS', 'ar' => 'جي إل إس', 'description_en' => 'Fleet sedan for small delegations', 'description_ar' => 'سيدان أسطولي لوفود صغيرة'],
                        ],
                    ],
                    'i20' => [
                        'types' => [
                            ['en' => 'Hatchback', 'ar' => 'هاتشباك', 'description_en' => 'Small hatch common in urban and airport fleets', 'description_ar' => 'هاتشباك صغير شائع في المدينة والمطار'],
                        ],
                    ],
                    'Tucson' => [
                        'types' => [
                            ['en' => 'GLS', 'ar' => 'جي إل إس', 'description_en' => 'SUV for hotel guest transfer', 'description_ar' => 'دفع رباعي لنقل ضيوف الفنادق'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Hyundai', 'description' => 'H1 and H350 are staples of Egyptian group and shuttle fleets'],
                'ar' => ['title' => 'هيونداي', 'description' => 'إتش 1 وإتش 350 من أساسيات أساطيل النقل الجماعي في مصر'],
                'country_id' => 207,
            ],
            [
                'slug' => 'nissan',
                'models' => [
                    'Urvan' => [
                        'types' => [
                            ['en' => 'NV350 14-seat', 'ar' => 'إن في 350 - 14', 'description_en' => 'Workhorse microbus for urban routes', 'description_ar' => 'مايكروباص عملي للخطوط الحضرية'],
                            ['en' => 'NV350 Panel', 'ar' => 'إن في 350 بضائع', 'description_en' => 'Panel van for support', 'description_ar' => 'فان بضائع للدعم'],
                        ],
                    ],
                    'Civilian' => [
                        'types' => [
                            ['en' => '26-seat', 'ar' => '26 مقعد', 'description_en' => 'Minibus for tourism packages', 'description_ar' => 'ميني باص لباقات سياحية'],
                        ],
                    ],
                    'Sunny' => [
                        'types' => [
                            ['en' => 'EX-Saloon', 'ar' => 'إي إكس سيدان', 'description_en' => 'Economy fleet sedan, common taxi replacement', 'description_ar' => 'سيدان اقتصادي شائع كبديل أجرة'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Nissan', 'description' => 'Urvan widely used for microbus and shuttle work in Egypt'],
                'ar' => ['title' => 'نيسان', 'description' => 'أورفان شائع جداً لعمل المايكروباص والنقل المؤقت في مصر'],
                'country_id' => 110,
            ],
            [
                'slug' => 'iveco',
                'models' => [
                    'Daily' => [
                        'types' => [
                            ['en' => '35C15 Minibus', 'ar' => '35C15 ميني باص', 'description_en' => 'European chassis popular with charter operators', 'description_ar' => 'هيكل أوروبي يفضله مكاتب النقل'],
                            ['en' => '50C18 Van', 'ar' => '50C18 فان', 'description_en' => 'High-roof cargo and crew', 'description_ar' => 'سقف عالي للطاقم والبضائع'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Iveco', 'description' => 'Daily minibus builds common in commercial fleets'],
                'ar' => ['title' => 'إيفيكو', 'description' => 'دايلي ميني باص شائع في الأساطيل التجارية'],
                'country_id' => 83,
            ],
            [
                'slug' => 'yutong',
                'models' => [
                    'ZK6122' => [
                        'types' => [
                            ['en' => '47-seat Coach', 'ar' => '47 مقعد', 'description_en' => 'Chinese coach common for intercity lines', 'description_ar' => 'أتوبيس صيني شائع للخطوط بين المدن'],
                            ['en' => '51-seat Tourism', 'ar' => '51 مقعد سياحة', 'description_en' => 'High-deck tourism configuration', 'description_ar' => 'تجهيز سياحي بسطح مرتفع'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Yutong', 'description' => 'Imported coaches often seen on Egyptian highway tourism'],
                'ar' => ['title' => 'يوتونج', 'description' => 'أتوبيسات مستوردة تظهر كثيراً في السياحة على الطرق السريعة'],
                'country_id' => $chinaCountryId,
            ],
            [
                'slug' => 'king-long',
                'models' => [
                    'XMQ6127' => [
                        'types' => [
                            ['en' => '49-seat', 'ar' => '49 مقعد', 'description_en' => 'Tour coach for Red Sea and Luxor circuits', 'description_ar' => 'سياحة للبحر الأحمر والأقصر'],
                        ],
                    ],
                ],
                'en' => ['title' => 'King Long', 'description' => 'Tourism fleet coaches in resort and cruise transfer work'],
                'ar' => ['title' => 'كينج لونج', 'description' => 'أتوبيسات سياحة في المنتجعات ونقل الرحلات البحرية'],
                'country_id' => $chinaCountryId,
            ],
            [
                'slug' => 'mitsubishi-fuso',
                'models' => [
                    'Rosa' => [
                        'types' => [
                            ['en' => '25-seat', 'ar' => '25 مقعد', 'description_en' => 'Compact bus for schools and staff', 'description_ar' => 'أتوبيس مدمج للمدارس والموظفين'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Mitsubishi Fuso', 'description' => 'Rosa midibuses used on tight urban and campus routes'],
                'ar' => ['title' => 'ميتسوبيشي فوسو', 'description' => 'روزا للطرق الضيقة والحرم الجامعي'],
                'country_id' => 110,
            ],
            [
                'slug' => 'kia',
                'models' => [
                    'Carnival' => [
                        'types' => [
                            ['en' => '9-seat', 'ar' => '9 مقاعد', 'description_en' => 'Large MPV for family groups and hotel VIP', 'description_ar' => 'ميني فان عائلي وضيوف فنادق'],
                        ],
                    ],
                    'Cerato' => [
                        'types' => [
                            ['en' => 'EX', 'ar' => 'إي إكس', 'description_en' => 'Fleet sedan for small business travel', 'description_ar' => 'سيدان أسطولي لسفر الأعمال'],
                        ],
                    ],
                    'Rio' => [
                        'types' => [
                            ['en' => 'Hatchback', 'ar' => 'هاتشباك', 'description_en' => 'Economy hatch for light-duty shuttle', 'description_ar' => 'هاتشباك اقتصادي لنقل خفيف'],
                        ],
                    ],
                ],
                'en' => ['title' => 'Kia', 'description' => 'Carnival MPVs used for premium small-group transport'],
                'ar' => ['title' => 'كيا', 'description' => 'كارنفال لنقل مجموعات صغيرة فاخرة'],
                'country_id' => 207,
            ],
        ];

        foreach ($brands as $index => $brandData) {
            $vehicleBrand = VehicleBrand::create([
                'logo_white' => null,
                'logo_black' => null,
                'status' => 1,
                'order' => $index + 1,
                'country_id' => $brandData['country_id'] ?? 65, // Default country ID
                'created_by' => 1,
                'title:en' => $brandData['en']['title'],
                'description:en' => $brandData['en']['description'],
                'slug:en' => $brandData['slug'],
                'title:ar' => $brandData['ar']['title'],
                'description:ar' => $brandData['ar']['description'],
                'slug:ar' => $brandData['slug'],
            ]);

            foreach ($brandData['models'] as $modelTitle => $modelData) {
                $slug = strtolower(str_replace([' ', '-'], '_', $modelTitle));
                $vehicleModel = VehicleModel::create([
                    'vehicle_brand_id' => $vehicleBrand->id,
                    'base_image' => null,
                    'status' => 1,
                    'order' => array_search($modelTitle, array_keys($brandData['models'])) + 1,
                    'country_id' => $brandData['country_id'] ?? 65,
                    'created_by' => 1,
                    'title:en' => $modelTitle,
                    'description:en' => $modelTitle.' model by '.$brandData['en']['title'],
                    'slug:en' => $slug,
                    'title:ar' => $modelTitle,
                    'description:ar' => 'موديل '.$modelTitle.' من '.$brandData['ar']['title'],
                    'slug:ar' => $slug,
                ]);

                // Create types for each model from the types array
                $types = $modelData['types'] ?? [
                    ['en' => 'Base', 'ar' => 'بيس', 'description_en' => 'Base trim level', 'description_ar' => 'مستوى التجهيز الأساسي'],
                    ['en' => 'Premium', 'ar' => 'بريميوم', 'description_en' => 'Premium trim level', 'description_ar' => 'مستوى التجهيز الفاخر'],
                ];

                foreach ($types as $typeIndex => $typeData) {
                    $typeSlug = strtolower(str_replace([' ', '-', '.'], '_', $typeData['en']));
                    VehicleModelType::create([
                        'vehicle_brand_id' => $vehicleBrand->id,
                        'vehicle_model_id' => $vehicleModel->id,
                        'status' => 1,
                        'order' => $typeIndex + 1,
                        'created_by' => 1,
                        'updated_by' => 1,
                        'title:en' => $typeData['en'],
                        'description:en' => $typeData['description_en'],
                        'slug:en' => $typeSlug,
                        'title:ar' => $typeData['ar'],
                        'description:ar' => $typeData['description_ar'],
                        'slug:ar' => $typeSlug,
                    ]);
                }
            }
        }

        // Now create actual vehicle records with driver assignments
        $this->createVehiclesWithDrivers();
    }

    /**
     * Create actual vehicle records assigned to drivers
     */
    private function createVehiclesWithDrivers()
    {
        // Get all active drivers
        $drivers = Driver::where('status', 1)
            ->where('blocked', 0)
            ->with('license')
            ->get();

        if ($drivers->isEmpty()) {
            $this->command->warn('No active drivers found. Please run DriverSeeder first.');

            return;
        }

        // Get Egypt as default country
        $egypt = Country::where('code', 'EG')->first() ?? Country::first();

        // Get vehicle model types to assign to vehicles
        $vehicleModelTypes = VehicleModelType::with(['brand', 'model'])->get();

        $groupTransportTypes = $vehicleModelTypes->filter(
            fn ($t) => $this->isGroupTransportModel($t->model->title)
        );
        $passengerTypes = $vehicleModelTypes->filter(
            fn ($t) => ! $this->isGroupTransportModel($t->model->title)
        );

        $stats = [
            'created' => 0,
            'failed' => 0,
            'group_transport' => 0,
            'passenger' => 0,
            'body_type' => [],
            'fuel' => [],
            'gearbox' => [],
            'brand' => [],
            'model' => [],
        ];

        // Create vehicles for each driver (one vehicle per driver)
        $vehicleCounter = 1;
        foreach ($drivers as $index => $driver) {
            if ($vehicleModelTypes->isEmpty()) {
                break;
            }

            // ~80% group transport (microbus / minibus / coach fleet), ~20% sedans & SUVs common in Egypt
            $wantGroup = random_int(1, 100) <= self::GROUP_TRANSPORT_FLEET_SHARE_PERCENT;
            if ($wantGroup && $groupTransportTypes->isNotEmpty()) {
                $vehicleType = $groupTransportTypes->random();
            } elseif (! $wantGroup && $passengerTypes->isNotEmpty()) {
                $vehicleType = $passengerTypes->random();
            } elseif ($groupTransportTypes->isNotEmpty()) {
                $vehicleType = $groupTransportTypes->random();
            } else {
                $vehicleType = $vehicleModelTypes->random();
            }

            $modelTitle = $vehicleType->model->title;
            $isGroup = $this->isGroupTransportModel($modelTitle);

            // Determine body type based on vehicle category
            $bodyType = $this->determineBodyType($modelTitle);

            // Determine fuel type based on model name
            $fuelType = $this->determineFuelType($modelTitle);

            $gearBox = $this->determineGearbox($modelTitle);

            $plateNumber = $this->generateEgyptianStylePlateNumber($vehicleCounter);

            $year = $isGroup
                ? random_int(2013, 2024)
                : random_int(2018, 2024);

            $currentMileage = $isGroup
                ? random_int(55_000, 340_000)
                : random_int(12_000, 155_000);

            // Create vehicle
            try {
                Vehicle::create([
                    'driver_id' => $driver->id,
                    'vehicle_brand_id' => $vehicleType->vehicle_brand_id,
                    'vehicle_model_id' => $vehicleType->vehicle_model_id,
                    'vehicle_model_type_id' => $vehicleType->id,
                    'country_id' => $egypt->id ?? null,
                    'year' => $year,
                    'body_type' => $bodyType,
                    'fuel_type' => $fuelType,
                    'gearbox' => $gearBox,
                    'status' => VehicleStatusEnum::ACTIVE->value,
                    'created_by' => 1,
                    'plate_number' => $plateNumber,
                    'capacity' => $this->determineCapacity($bodyType),
                    'insurance_expiry' => now()->addMonths(random_int(1, 14)),
                    'registration_expiry' => now()->addYears(random_int(1, 4)),
                    'current_mileage' => $currentMileage,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $stats['created']++;
                if ($isGroup) {
                    $stats['group_transport']++;
                } else {
                    $stats['passenger']++;
                }

                $bodyLabel = VehicleBodyTypeEnum::tryFrom($bodyType)?->name ?? (string) $bodyType;
                $stats['body_type'][$bodyLabel] = ($stats['body_type'][$bodyLabel] ?? 0) + 1;

                $fuelLabel = FuelTypeEnum::tryFrom((int) $fuelType)?->name ?? 'unknown';
                $stats['fuel'][$fuelLabel] = ($stats['fuel'][$fuelLabel] ?? 0) + 1;

                $gearLabel = GearBoxEnum::tryFrom((int) $gearBox)?->name ?? 'unknown';
                $stats['gearbox'][$gearLabel] = ($stats['gearbox'][$gearLabel] ?? 0) + 1;

                $brandTitle = $vehicleType->brand?->title ?? 'unknown';
                $stats['brand'][$brandTitle] = ($stats['brand'][$brandTitle] ?? 0) + 1;

                $stats['model'][$modelTitle] = ($stats['model'][$modelTitle] ?? 0) + 1;
            } catch (\Exception $e) {
                $stats['failed']++;
                // Log error but continue with next vehicle
                $this->command->warn("Failed to create vehicle for driver {$driver->id}: ".$e->getMessage());

                continue;
            }

            $vehicleCounter++;
        }

        $poolCreated = $this->createPoolVehicles($vehicleCounter, $vehicleModelTypes, $groupTransportTypes, $passengerTypes, $egypt, $stats);
        $stats['pool_unassigned'] = $poolCreated;

        $this->command->newLine();
        $this->command->info('Vehicle seeder completed successfully.');
        $this->printVehicleCreationStatistics($stats);

        $this->command->info('Total vehicles created: '.$stats['created']);
        if ($stats['failed'] > 0) {
            $this->command->warn('Failed vehicle rows: '.$stats['failed']);
        }

        $this->seedStatistics('VehicleSeeder', [
            'Vehicles created (this run)' => $stats['created'],
            'Pool vehicles (no driver)' => $stats['pool_unassigned'] ?? 0,
            'Failed creates' => $stats['failed'],
            'Group transport' => $stats['group_transport'],
            'Passenger (sedan/SUV)' => $stats['passenger'],
            'Rows in vehicles table' => Vehicle::count(),
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \Modules\Vehicle\App\Models\VehicleModelType>  $vehicleModelTypes
     * @param  \Illuminate\Support\Collection<int, \Modules\Vehicle\App\Models\VehicleModelType>  $groupTransportTypes
     * @param  \Illuminate\Support\Collection<int, \Modules\Vehicle\App\Models\VehicleModelType>  $passengerTypes
     * @param  array<string, mixed>  $stats  Mutated in place (created, failed, group_transport, passenger, body_type, fuel, gearbox, brand, model).
     */
    private function createPoolVehicles(
        int $startCounter,
        $vehicleModelTypes,
        $groupTransportTypes,
        $passengerTypes,
        ?Country $egypt,
        array &$stats
    ): int {
        if (self::ADDITIONAL_POOL_VEHICLES <= 0 || $vehicleModelTypes->isEmpty()) {
            return 0;
        }

        $created = 0;
        $vehicleCounter = $startCounter;

        for ($k = 0; $k < self::ADDITIONAL_POOL_VEHICLES; $k++) {
            $wantGroup = random_int(1, 100) <= self::GROUP_TRANSPORT_FLEET_SHARE_PERCENT;
            if ($wantGroup && $groupTransportTypes->isNotEmpty()) {
                $vehicleType = $groupTransportTypes->random();
            } elseif (! $wantGroup && $passengerTypes->isNotEmpty()) {
                $vehicleType = $passengerTypes->random();
            } elseif ($groupTransportTypes->isNotEmpty()) {
                $vehicleType = $groupTransportTypes->random();
            } else {
                $vehicleType = $vehicleModelTypes->random();
            }

            $modelTitle = $vehicleType->model->title;
            $isGroup = $this->isGroupTransportModel($modelTitle);
            $bodyType = $this->determineBodyType($modelTitle);
            $fuelType = $this->determineFuelType($modelTitle);
            $gearBox = $this->determineGearbox($modelTitle);
            $plateNumber = $this->generateEgyptianStylePlateNumber($vehicleCounter);

            $year = $isGroup
                ? random_int(2013, 2024)
                : random_int(2018, 2024);

            $currentMileage = $isGroup
                ? random_int(55_000, 340_000)
                : random_int(12_000, 155_000);

            try {
                Vehicle::create([
                    'driver_id' => null,
                    'vehicle_brand_id' => $vehicleType->vehicle_brand_id,
                    'vehicle_model_id' => $vehicleType->vehicle_model_id,
                    'vehicle_model_type_id' => $vehicleType->id,
                    'country_id' => $egypt->id ?? null,
                    'year' => $year,
                    'body_type' => $bodyType,
                    'fuel_type' => $fuelType,
                    'gearbox' => $gearBox,
                    'status' => VehicleStatusEnum::ACTIVE->value,
                    'created_by' => 1,
                    'plate_number' => $plateNumber,
                    'capacity' => $this->determineCapacity($bodyType),
                    'insurance_expiry' => now()->addMonths(random_int(1, 14)),
                    'registration_expiry' => now()->addYears(random_int(1, 4)),
                    'current_mileage' => $currentMileage,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $stats['created']++;
                $created++;
                if ($isGroup) {
                    $stats['group_transport']++;
                } else {
                    $stats['passenger']++;
                }

                $bodyLabel = VehicleBodyTypeEnum::tryFrom($bodyType)?->name ?? (string) $bodyType;
                $stats['body_type'][$bodyLabel] = ($stats['body_type'][$bodyLabel] ?? 0) + 1;

                $fuelLabel = FuelTypeEnum::tryFrom((int) $fuelType)?->name ?? 'unknown';
                $stats['fuel'][$fuelLabel] = ($stats['fuel'][$fuelLabel] ?? 0) + 1;

                $gearLabel = GearBoxEnum::tryFrom((int) $gearBox)?->name ?? 'unknown';
                $stats['gearbox'][$gearLabel] = ($stats['gearbox'][$gearLabel] ?? 0) + 1;

                $brandTitle = $vehicleType->brand?->title ?? 'unknown';
                $stats['brand'][$brandTitle] = ($stats['brand'][$brandTitle] ?? 0) + 1;

                $stats['model'][$modelTitle] = ($stats['model'][$modelTitle] ?? 0) + 1;
            } catch (\Exception $e) {
                $stats['failed']++;
                $this->command->warn('Failed to create pool vehicle: '.$e->getMessage());
            }

            $vehicleCounter++;
        }

        if ($created > 0) {
            $this->command->info("Pool vehicles (no driver) created: {$created}");
        }

        return $created;
    }

    /**
     * Print counts and shares to the terminal after seeding vehicles.
     *
     * @param  array<string, mixed>  $stats
     */
    private function printVehicleCreationStatistics(array $stats): void
    {
        $n = $stats['created'];
        if ($n === 0) {
            $this->command->warn('No vehicle rows were created; statistics skipped.');

            return;
        }

        $pct = static fn (int $c): string => round(100 * $c / $n, 1).'%';

        $this->command->line('<fg=cyan>── Vehicle seed statistics (added rows) ──</>');

        $this->command->table(
            ['Fleet mix', 'Count', 'Share'],
            [
                ['Group transport', (string) $stats['group_transport'], $pct($stats['group_transport'])],
                ['Passenger (sedan / SUV)', (string) $stats['passenger'], $pct($stats['passenger'])],
            ]
        );

        arsort($stats['body_type']);
        $this->command->line('<fg=cyan>By body type</>');
        $this->command->table(
            ['Body type', 'Count', 'Share'],
            collect($stats['body_type'])->map(fn ($c, $label) => [
                $label,
                (string) $c,
                $pct((int) $c),
            ])->values()->all()
        );

        arsort($stats['fuel']);
        $this->command->line('<fg=cyan>By fuel</>');
        $this->command->table(
            ['Fuel', 'Count', 'Share'],
            collect($stats['fuel'])->map(fn ($c, $label) => [
                $label,
                (string) $c,
                $pct((int) $c),
            ])->values()->all()
        );

        arsort($stats['gearbox']);
        $this->command->line('<fg=cyan>By gearbox</>');
        $this->command->table(
            ['Gearbox', 'Count', 'Share'],
            collect($stats['gearbox'])->map(fn ($c, $label) => [
                $label,
                (string) $c,
                $pct((int) $c),
            ])->values()->all()
        );

        arsort($stats['brand']);
        $this->command->line('<fg=cyan>By brand</>');
        $this->command->table(
            ['Brand', 'Count', 'Share'],
            collect($stats['brand'])->take(15)->map(fn ($c, $label) => [
                $label,
                (string) $c,
                $pct((int) $c),
            ])->values()->all()
        );

        $brandTotal = array_sum($stats['brand']);
        if ($brandTotal > 0 && count($stats['brand']) > 15) {
            $this->command->line('  <fg=gray>('.(count($stats['brand']) - 15).' more brand(s) omitted; narrow console table.)</>');
        }

        arsort($stats['model']);
        $this->command->line('<fg=cyan>By model (top 12)</>');
        $this->command->table(
            ['Model', 'Count', 'Share'],
            collect($stats['model'])->take(12)->map(fn ($c, $label) => [
                $label,
                (string) $c,
                $pct((int) $c),
            ])->values()->all()
        );

        $this->command->newLine();
    }

    /**
     * Passenger models (sedan / hatchback / SUV) — remainder of fleet is group transport.
     */
    private function isGroupTransportModel(string $modelTitle): bool
    {
        $m = strtolower($modelTitle);
        $passenger = ['corolla', 'camry', 'elantra', 'tucson', 'sunny', 'cerato', 'yaris', 'i20', 'rio'];

        foreach ($passenger as $p) {
            if (str_contains($m, $p)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Egyptian-style plate: four Western digits + space + two Arabic letters (governorate / series band),
     * as commonly seen on private and transport vehicles. Uniqueness scales with $sequence (9000 numbers × letter pairs).
     */
    private function generateEgyptianStylePlateNumber(int $sequence): string
    {
        // Two-letter Arabic bands used on real Egyptian plates (examples vary by governorate and issuance year).
        $letterPairs = [
            'ب ج', 'س ي', 'ص ق', 'ر س', 'ل م', 'ن و', 'ع ف', 'ك ل', 'م ن', 'هـ و',
            'د ذ', 'ط ظ', 'ق ك', 'ج ح', 'خ د', 'ش س', 'ت ث', 'غ ف', 'ح خ', 'ذ ز',
        ];

        $index = max(0, $sequence - 1);
        $digits = 1000 + ($index % 9000);
        $pair = $letterPairs[intdiv($index, 9000) % count($letterPairs)];

        return sprintf('%d %s', $digits, $pair);
    }

    /**
     * Determine body type based on model name (group-transport–oriented catalog).
     */
    private function determineBodyType(string $modelName): int
    {
        $m = strtolower($modelName);

        if (str_contains($m, 'tourismo') || str_contains($m, 'zk6122') || str_contains($m, 'xmq6127')) {
            return VehicleBodyTypeEnum::BUS->value;
        }

        if (
            str_contains($m, 'coaster')
            || str_contains($m, 'civilian')
            || str_contains($m, 'county')
            || str_contains($m, 'rosa')
            || str_contains($m, 'sprinter')
            || str_contains($m, 'daily')
        ) {
            return VehicleBodyTypeEnum::MINIBUS->value;
        }

        if (str_contains($m, 'hiace') || str_contains($m, 'urvan') || $m === 'h1') {
            return VehicleBodyTypeEnum::MICROBUS->value;
        }

        if (str_contains($m, 'h350') || str_contains($m, 'panel')) {
            return VehicleBodyTypeEnum::VAN->value;
        }

        if (str_contains($m, 'vito') || str_contains($m, 'carnival')) {
            return VehicleBodyTypeEnum::MINIVAN->value;
        }

        if (str_contains($m, 'yaris') || str_contains($m, 'i20') || $m === 'rio') {
            return VehicleBodyTypeEnum::HATCHBACK->value;
        }

        if (str_contains($m, 'tucson')) {
            return VehicleBodyTypeEnum::SUV->value;
        }

        // Corolla, Camry, Elantra, Sunny, Cerato → sedan
        return VehicleBodyTypeEnum::SEDAN->value;
    }

    /**
     * Determine fuel type based on model name
     */
    private function determineFuelType(string $modelName): ?int
    {
        $m = strtolower($modelName);

        if (str_contains($m, 'hybrid')) {
            return FuelTypeEnum::HYBRID->value;
        }

        if (
            str_contains($m, 'hiace')
            || str_contains($m, 'sprinter')
            || str_contains($m, 'coaster')
            || str_contains($m, 'urvan')
            || $m === 'h1'
            || str_contains($m, 'h350')
            || str_contains($m, 'county')
            || str_contains($m, 'tourismo')
            || str_contains($m, 'zk6122')
            || str_contains($m, 'xmq6127')
            || str_contains($m, 'rosa')
            || str_contains($m, 'daily')
            || str_contains($m, 'civilian')
            || str_contains($m, 'vito')
            || str_contains($m, 'iveco')
        ) {
            return FuelTypeEnum::DIESEL->value;
        }

        if (random_int(1, 100) <= 8 && (str_contains($m, 'sunny') || str_contains($m, 'cerato') || $m === 'rio')) {
            return FuelTypeEnum::LPG->value;
        }

        return FuelTypeEnum::PETROL->value;
    }

    /**
     * Determine gearbox type based on model name
     */
    private function determineGearbox(string $modelName): ?int
    {
        $m = strtolower($modelName);

        if (str_contains($m, 'hiace') && random_int(1, 100) <= 58) {
            return GearBoxEnum::MANUAL->value;
        }

        if (
            str_contains($m, 'coaster')
            || str_contains($m, 'tourismo')
            || str_contains($m, 'zk6122')
            || str_contains($m, 'xmq6127')
            || str_contains($m, 'sprinter')
            || str_contains($m, 'daily')
        ) {
            return GearBoxEnum::AUTOMATIC->value;
        }

        if (str_contains($m, 'camry') || str_contains($m, 'tucson') || str_contains($m, 'carnival')) {
            return GearBoxEnum::AUTOMATIC->value;
        }

        if (str_contains($m, 'corolla') || str_contains($m, 'elantra') || str_contains($m, 'cerato')
            || str_contains($m, 'yaris') || str_contains($m, 'i20') || $m === 'rio') {
            return random_int(1, 100) <= 72 ? GearBoxEnum::AUTOMATIC->value : GearBoxEnum::MANUAL->value;
        }

        // Older microbuses and vans often manual
        if (str_contains($m, 'urvan') || str_contains($m, 'h1') || str_contains($m, 'h350')) {
            return random_int(1, 100) <= 45 ? GearBoxEnum::MANUAL->value : GearBoxEnum::AUTOMATIC->value;
        }

        return GearBoxEnum::AUTOMATIC->value;
    }

    /**
     * Determine capacity based on body type
     */
    private function determineCapacity(int $bodyType): int
    {
        return match ($bodyType) {
            VehicleBodyTypeEnum::BUS->value => random_int(38, 55),
            VehicleBodyTypeEnum::MINIBUS->value => random_int(16, 34),
            VehicleBodyTypeEnum::MICROBUS->value => random_int(11, 16),
            VehicleBodyTypeEnum::VAN->value => random_int(7, 16),
            VehicleBodyTypeEnum::MINIVAN->value => random_int(7, 9),
            VehicleBodyTypeEnum::SUV->value => random_int(5, 7),
            VehicleBodyTypeEnum::SEDAN->value => random_int(4, 5),
            VehicleBodyTypeEnum::HATCHBACK->value => random_int(4, 5),
            default => random_int(4, 5),
        };
    }
}
