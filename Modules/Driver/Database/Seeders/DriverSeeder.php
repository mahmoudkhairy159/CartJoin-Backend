<?php

namespace Modules\Driver\Database\Seeders;

use App\Support\PhoneNormalizer;
use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Driver\App\Enums\DriverLicenseClass;
use Modules\Driver\App\Enums\DriverLicensePlateType;
use Modules\Driver\App\Models\Driver;

class DriverSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /** Extra active, verified drivers for a larger fleet (beyond named seed accounts). */
    private const ADDITIONAL_FLEET_DRIVERS = 55;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $predefinedDrivers = [
            [
                'name' => 'Mahmoud Khairy',
                'username' => 'mahmoud.khairy',
                'email' => 'mahmoud.khairy@mentmena.com',
                'phone' => '01117507344',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Test Driver',
                'username' => 'test.driver',
                'email' => 'test.driver@mentmena.com',
                'phone' => '01099900002',
                'password' => 'Alouf@12345',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Mahmoud Osama',
                'username' => 'mahmoud.osama',
                'email' => 'ma.osama@ment.com',
                'phone' => '01025688093',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Yousef Khalil',
                'username' => 'yousef.khalil',
                'email' => 'y.khalil@mentmena.com',
                'phone' => '01117507354',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Ahmed Nouby',
                'username' => 'ahmed.nouby',
                'email' => 'ahmed.nouby@mentmena.com',
                'phone' => '01012345678',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Ahmed Eissa',
                'username' => 'ahmed.eissa',
                'email' => 'ahmed.eissa@mentmena.com',
                'phone' => '01025323205',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],

            [
                'name' => 'Ahmed Adel',
                'username' => 'ahmed.adel',
                'email' => 'ahmed.adel@mentmena.com',
                'phone' => '01023456789',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Salah Mohsen',
                'username' => 'salah.mohsen',
                'email' => 'salah.mohsen@mentmena.com',
                'phone' => '01034567890',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Abdullah Ali',
                'username' => 'abdullah.ali',
                'email' => 'abdullah.ali@mentmena.com',
                'phone' => '01045678901',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Ali Younis',
                'username' => 'ali.younis',
                'email' => 'ali.younis@mentmena.com',
                'phone' => '01056789012',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],

            // Vendor Drivers (from vendor seeder)
            [
                'name' => 'Hany El Sayed',
                'username' => 'hany.elsayed',
                'email' => 'hany.elsayed@cairomotors.com',
                'phone' => '01020012345',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Mohab Mostafa',
                'username' => 'mohab.mostafa',
                'email' => 'mohab.mostafa@alexmotors.com',
                'phone' => '01020123456',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Ibrahim Fouad',
                'username' => 'ibrahim.fouad',
                'email' => 'ibrahim.fouad@deltaauto.com',
                'phone' => '01020234567',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Tarek Khalil',
                'username' => 'tarek.khalil',
                'email' => 'tarek.khalil@elmasria.com',
                'phone' => '01020345678',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Amr Shokry',
                'username' => 'amr.shokry',
                'email' => 'amr.shokry@nilemotors.com',
                'phone' => '01020456789',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],

            // Vendor Staff Drivers
            [
                'name' => 'Yasser Samir',
                'username' => 'yasser.samir',
                'email' => 'yasser.samir@cairomotors.com',
                'phone' => '01020022334',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Osama Hassan',
                'username' => 'osama.hassan',
                'email' => 'osama.hassan@cairomotors.com',
                'phone' => '01020033445',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Maged Adel',
                'username' => 'maged.adel',
                'email' => 'maged.adel@alexmotors.com',
                'phone' => '01020122334',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Basem Radi',
                'username' => 'basem.radi',
                'email' => 'basem.radi@deltaauto.com',
                'phone' => '01020233445',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Ayman Helmy',
                'username' => 'ayman.helmy',
                'email' => 'ayman.helmy@elmasria.com',
                'phone' => '01020344556',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Sherif Zidan',
                'username' => 'sherif.zidan',
                'email' => 'sherif.zidan@nilemotors.com',
                'phone' => '01020455667',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],

            // Test Drivers with different statuses
            [
                'name' => 'Test Pending Driver',
                'username' => 'test.pending.driver',
                'email' => 'test.pending.egyptian@example.com',
                'phone' => '01055511111',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => null,
                'phone_verified_at' => null,
            ],
            [
                'name' => 'Test Blocked Driver',
                'username' => 'test.blocked.driver',
                'email' => 'test.blocked.egyptian@example.com',
                'phone' => '01055522222',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 1,
                'email_verified_at' => null,
                'phone_verified_at' => null,
            ],
            [
                'name' => 'Test Inactive Driver',
                'username' => 'test.inactive.driver',
                'email' => 'test.inactive.egyptian@example.com',
                'phone' => '01055533333',
                'password' => '12345678',
                'status' => 0,
                'blocked' => 0,
                'email_verified_at' => null,
                'phone_verified_at' => null,
            ],

            // Customer/End Driver Examples
            [
                'name' => 'Kareem Nader',
                'username' => 'kareem.nader',
                'email' => 'kareem.nader@example.com',
                'phone' => '01025678901',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Ehab Gamal',
                'username' => 'ehab.gamal',
                'email' => 'ehab.gamal@example.com',
                'phone' => '01026789123',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
            [
                'name' => 'Ossama Fathy',
                'username' => 'ossama.fathy',
                'email' => 'ossama.fathy@example.com',
                'phone' => '01027891234',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ],
        ];

        $allDriverDefinitions = array_merge($predefinedDrivers, $this->additionalFleetDriverDefinitions());

        // Create all predefined + generated fleet drivers
        $drivers = [];
        foreach ($allDriverDefinitions as $driverData) {
            $driver = Driver::firstOrCreate(['username' => $driverData['username']], $driverData);
            $drivers[] = $driver;
        }

        // Get some sample data for seeding
        $egyptCountry = Country::where('code', 'EG')->first();
        $cairoCity = City::whereHas('translations', function ($query) {
            $query->where('name', 'like', '%Cairo%')->orWhere('name', 'like', '%القاهرة%');
        })->first();

        // Fallback to first country and city if not found
        if (! $egyptCountry) {
            $egyptCountry = Country::first();
        }
        if (! $cairoCity) {
            $cairoCity = City::first();
        }

        // Create profiles and licenses for all drivers
        $counter = 0;
        foreach ($drivers as $driver) {
            // Skip if driver is null
            if (! $driver) {
                continue;
            }

            $counter++;

            // Create driver profile with realistic data
            $driver->profile()->firstOrCreate(
                ['driver_id' => $driver->id],
                [
                    'preferred_locale' => 'ar',
                    'dark_mode' => rand(0, 1),
                    'bio' => 'Professional driver with '.rand(2, 15).' years of experience in transportation and logistics.',
                    'preferences' => [
                        'notifications' => true,
                        'email_notifications' => true,
                        'push_notifications' => true,
                        'language' => 'ar',
                    ],
                    'additional_information' => [
                        'alternative_email' => 'backup'.$driver->id.'@example.com',
                        'website' => null,
                        'linkedin' => null,
                    ],
                    'date_of_birth' => now()->subYears(rand(25, 50))->subMonths(rand(0, 11))->subDays(rand(0, 30)),
                    'nationality' => $egyptCountry?->id,
                    'national_id' => '3'.rand(100000000, 999999999),
                    'home_area' => $cairoCity?->id,
                    'address' => 'Street '.rand(1, 100).', Cairo Governorate, Egypt',
                    'address_latitude' => 30.0 + (rand(0, 600) / 1000),
                    'address_longitude' => 31.0 + (rand(0, 600) / 1000),
                    'parking_address' => 'Parking Area '.rand(1, 50).', Cairo Governorate, Egypt',
                    'parking_latitude' => 30.0 + (rand(0, 600) / 1000),
                    'parking_longitude' => 31.0 + (rand(0, 600) / 1000),
                    'alternate_number' => '01'.rand(100000000, 999999999),
                    'emergency_contact' => '01'.rand(100000000, 999999999),
                ]
            );

            // Create driver license with realistic data using enums
            $licenseClassValues = DriverLicenseClass::values();
            shuffle($licenseClassValues);
            $randomLicenseClasses = array_slice($licenseClassValues, 0, rand(1, 3));

            $plateTypeValues = DriverLicensePlateType::values();
            shuffle($plateTypeValues);
            $randomPlateTypes = array_slice($plateTypeValues, 0, rand(1, 2));

            $driver->license()->firstOrCreate(
                ['driver_id' => $driver->id],
                [
                    'license_number' => 'EG-'.str_pad($driver->id, 8, '0', STR_PAD_LEFT).'-'.rand(100, 999),
                    'issue_date' => now()->subYears(rand(1, 10)),
                    'expiry_date' => now()->addYears(rand(1, 5)),
                    'plate_type' => $randomPlateTypes,
                    'issuing_authority' => 'Egyptian Traffic Authority',
                    'license_class' => $randomLicenseClasses,
                    'restrictions' => rand(0, 1) ? ['Glasses Required', 'Daylight Only'] : [],
                    'is_valid' => rand(0, 1) == 1, // Random validity for testing
                    'notes' => rand(0, 1) ? 'Professional driver license with clean record.' : null,
                ]
            );
        }

        $this->command->info('Enhanced Driver seeder completed successfully!');
        $this->command->info('Driver definitions in seeder: '.count($allDriverDefinitions).' (+'.self::ADDITIONAL_FLEET_DRIVERS.' fleet)');
        $this->command->info('Total profiles created: '.count($drivers));
        $this->command->info('Total licenses created: '.count($drivers));

        // Show summary by status
        $statusSummary = [
            'Active & Verified' => 0,
            'Active & Unverified' => 0,
            'Blocked' => 0,
            'Inactive' => 0,
        ];

        foreach ($allDriverDefinitions as $driverData) {
            if ($driverData['status'] == 0) {
                $statusSummary['Inactive']++;
            } elseif ($driverData['blocked'] == 1) {
                $statusSummary['Blocked']++;
            } elseif ($driverData['email_verified_at'] !== null && $driverData['phone_verified_at'] !== null) {
                $statusSummary['Active & Verified']++;
            } else {
                $statusSummary['Active & Unverified']++;
            }
        }

        $this->command->info('Drivers by status:');
        foreach ($statusSummary as $status => $count) {
            $this->command->info("  • {$status}: {$count} drivers");
        }

        // Normalize phone fields and mark phone as verified after seeding.
        Driver::query()
            ->select(['id', 'phone', 'pending_phone', 'phone_verified_at'])
            ->orderBy('id')
            ->chunkById(500, function ($chunk): void {
                foreach ($chunk as $driver) {
                    $normalizedPhone = PhoneNormalizer::normalizePhone($driver->phone);
                    $normalizedPendingPhone = PhoneNormalizer::normalizePhone($driver->pending_phone);

                    $payload = [];
                    if ($normalizedPhone !== null) {
                        $payload['phone'] = $normalizedPhone;
                        $payload['normalized_phone'] = $normalizedPhone;
                        if (! $driver->phone_verified_at) {
                            $payload['phone_verified_at'] = now();
                        }
                    }
                    if ($normalizedPendingPhone !== null) {
                        $payload['pending_phone'] = $normalizedPendingPhone;
                    }

                    if ($payload !== []) {
                        Driver::query()->whereKey($driver->id)->update($payload);
                    }
                }
            });

        $this->seedStatistics('DriverSeeder', [
            'Definitions in seeder' => count($allDriverDefinitions),
            'Additional fleet drivers' => self::ADDITIONAL_FLEET_DRIVERS,
            'Driver rows (firstOrCreate)' => Driver::count(),
            'Profiles ensured this run' => $counter,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function additionalFleetDriverDefinitions(): array
    {
        $rows = [];
        for ($i = 1; $i <= self::ADDITIONAL_FLEET_DRIVERS; $i++) {
            $n = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $rows[] = [
                'name' => 'Fleet Driver '.$n,
                'username' => 'fleet.driver.'.$n,
                'email' => 'fleet.driver.'.$n.'@seed.alouf.test',
                'phone' => '0108'.str_pad((string) (300_000 + $i), 7, '0', STR_PAD_LEFT),
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ];
        }

        return $rows;
    }
}
