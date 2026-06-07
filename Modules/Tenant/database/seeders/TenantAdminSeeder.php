<?php

declare(strict_types=1);

namespace Modules\Tenant\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Faker\Factory as Faker;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Models\WorkingHourSlot;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantAdmin;
use Modules\Tenant\App\Models\TenantRole;

class TenantAdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create('ar_EG'); // Arabic locale for Egyptian names

        // Ensure we have tenants and roles before creating admins
        $this->ensurePrerequisites();

        // Get all available tenants and roles
        $tenants = Tenant::all();
        $roles = TenantRole::all();

        if ($tenants->isEmpty()) {
            $this->command->warn('No tenants found. Please run TenantSeeder first.');
            $this->seedStatistics('TenantAdminSeeder', [
                'Status' => 'skipped — no tenants',
            ]);

            return;
        }

        if ($roles->isEmpty()) {
            $this->command->warn('No tenant roles found. Please run TenantAdminRoleSeeder first.');
            $this->seedStatistics('TenantAdminSeeder', [
                'Status' => 'skipped — no tenant roles',
            ]);

            return;
        }

        // Create predefined tenant admins for development/testing
        $this->createPredefinedAdmins($tenants, $roles);

        // Create additional random tenant admins
        $this->createRandomAdmins($tenants, $roles, $faker);

        $this->seedStatistics('TenantAdminSeeder', [
            'Predefined admins in seeder' => 11,
            'Random admins target' => 20,
            'Rows in tenant_admins' => TenantAdmin::count(),
        ]);
    }

    /**
     * Ensure prerequisites (tenants and roles) exist
     */
    private function ensurePrerequisites(): void
    {
        // Check if we need to run prerequisite seeders
        if (Tenant::count() === 0) {
            $this->command->info('Running TenantSeeder...');
            $this->call(TenantSeeder::class);
        }

        if (TenantRole::count() === 0) {
            $this->command->info('Running TenantAdminRoleSeeder...');
            $this->call(TenantAdminRoleSeeder::class);
        }
    }

    /**
     * Create predefined tenant admins for development and testing
     */
    private function createPredefinedAdmins($tenants, $roles): void
    {
        $tenantIdByCode = Tenant::query()->pluck('id', 'code')->all();

        $predefinedAdmins = [
            [
                'name' => 'Mahmoud Khairy',
                'username' => 'mahmoud.khairy',
                'email' => 'mahmoud.khairy@mentmena.com',
                'password' => '12345678',
                'phone' => '+20 1117507344',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            [
                'name' => 'Teacher Mahmoud Khairy',
                'username' => 'teacher.mahmoud.khairy',
                'email' => 'mahmoudkhairy15@gmail.com',
                'password' => '12345678',
                'phone' => '+20 1117507345',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN002',
            ],
            [
                'name' => 'Ahmed Eissa',
                'username' => 'ahmed.eissa',
                'email' => 'ahmed.eissa@mentmena.com',
                'password' => '12345678',
                'phone' => '+20 101 234 5678',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            [
                'name' => 'Ahmed Adel',
                'username' => 'ahmed.adel',
                'email' => 'ahmed.adel@mentmena.com',
                'password' => '12345678',
                'phone' => '+20 102 345 6789',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            [
                'name' => 'Salah Mohsen',
                'username' => 'salah.mohsen',
                'email' => 'salah.mohsen@mentmena.com',
                'password' => '12345678',
                'phone' => '+20 103 456 7890',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            [
                'name' => 'Abdullah Ali',
                'username' => 'abdullah.ali',
                'email' => 'abdullah.ali@mentmena.com',
                'phone' => '+20 104 567 8901',
                'password' => '12345678',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            [
                'name' => 'Ali Younis',
                'username' => 'ali.younis',
                'email' => 'ali.younis@mentmena.com',
                'phone' => '+20 105 678 9012',
                'password' => '12345678',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            [
                'name' => 'Assem Ammar',
                'username' => 'assem.ammar',
                'email' => 'assem.ammar@mentmena.com',
                'phone' => '+20 106 789 0123',
                'password' => '12345678',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            // Staging — Tenant admin (Mentmena) & corporate dashboard (TEN001 first corporate tenant in TenantSeeder)
            [
                'name' => 'Tenant Admin',
                'username' => 'test.tenant.admin',
                'email' => 'test.tenant.admin@mentmena.com',
                'phone' => '+20 109 990 0004',
                'password' => 'Alouf@12345',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],
            [
                'name' => 'Corporate Admin',
                'username' => 'test.corporate.admin',
                'email' => 'test.corporate.admin@mentmena.com',
                'phone' => '+20 109 990 0005',
                'password' => 'Alouf@12345',
                'role_id' => 1,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN001',
            ],
        ];

        foreach ($predefinedAdmins as $adminData) {
            $code = $adminData['tenant_code'] ?? null;
            unset($adminData['tenant_code']);
            $adminData['tenant_id'] = $code && isset($tenantIdByCode[$code])
                ? (int) $tenantIdByCode[$code]
                : (int) $tenants->first()->id;

            $this->createTenantAdmin($adminData, $tenants, $roles);
        }
    }

    /**
     * Create additional random tenant admins
     */
    private function createRandomAdmins($tenants, $roles, $faker): void
    {
        $randomAdminsCount = 20; // Create 20 additional random admins

        for ($i = 0; $i < $randomAdminsCount; $i++) {
            $tenant = $tenants->random();

            $adminData = [
                'name' => $faker->name(),
                'username' => $faker->unique()->userName(),
                'email' => $faker->unique()->safeEmail(),
                'phone' => $faker->unique()->phoneNumber(),
                'role_id' => 1, // Always use role_id = 1
                'tenant_id' => $tenant->id,
                'email_verified_at' => $faker->optional(0.8)->dateTimeBetween('-1 year', 'now'),
                'phone_verified_at' => $faker->optional(0.7)->dateTimeBetween('-1 year', 'now'),
                'password' => '12345678',
            ];

            $this->createTenantAdmin($adminData, $tenants, $roles);
        }
    }

    /**
     * Create a single tenant admin
     */
    private function createTenantAdmin(array $adminData, $tenants, $roles): void
    {
        try {


            // Always use role_id = 1 (Tenant Owner role)
            $adminData['role_id'] = 1;



            // Create or update tenant admin
            $tenantAdmin = TenantAdmin::updateOrCreate(
                ['email' => $adminData['email']],
                array_merge($adminData, [
                    'password' => $adminData['password'], // Default password
                    'status' => true,
                    'blocked' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'tenant_id' => $adminData['tenant_id'],
                ])
            );



            // Create working hours for the admin
            $this->createWorkingHours($tenantAdmin);

            $this->command->info("Created/Updated tenant admin: {$tenantAdmin->name} ({$tenantAdmin->email})");
        } catch (\Exception $e) {
            $this->command->error("Failed to create tenant admin '{$adminData['name']}': " . $e->getMessage());
        }
    }

    /**
     * Create working hours for a tenant admin
     */
    private function createWorkingHours(TenantAdmin $tenantAdmin): void
    {
        // Standard working schedule for Egyptian businesses
        $weeklySchedule = [
            1 => true,  // Sunday
            2 => true,  // Monday
            3 => true,  // Tuesday
            4 => true,  // Wednesday
            5 => true,  // Thursday
            6 => false, // Friday (usually closed)
            7 => true,  // Saturday
        ];

        foreach ($weeklySchedule as $day => $isOpen) {
            $workingHour = WorkingHour::updateOrCreate(
                [
                    'workable_type' => get_class($tenantAdmin),
                    'workable_id' => $tenantAdmin->id,
                    'day' => $day,
                ],
                [
                    'is_open' => $isOpen,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            if ($isOpen) {
                // Standard business hours: 9 AM to 6 PM
                WorkingHourSlot::updateOrCreate(
                    [
                        'working_hour_id' => $workingHour->id,
                    ],
                    [
                        'start_time' => '09:00:00',
                        'end_time' => '18:00:00',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }
    }
}
