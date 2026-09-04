<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Models\WorkingHourSlot;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Data\EgyptEcommerceCorporates;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\Database\Seeders\TenantSeeder;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;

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
        $roles = TenantRole::withoutGlobalScopes()->get();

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
        $this->createPredefinedAdmins($tenants);

        // Create static Egypt e-commerce tenant admins (one per corporate tenant)
        $egyptCount = $this->createEgyptEcommerceAdmins();

        // Create additional random tenant admins
        $this->createRandomAdmins($tenants, $faker);

        $this->seedStatistics('TenantAdminSeeder', [
            'Predefined admins in seeder' => 1,
            'Egypt e-commerce tenant admins' => $egyptCount,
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
    private function createPredefinedAdmins($tenants): void
    {
        $tenantIdByCode = Tenant::query()->pluck('id', 'code')->all();

        $predefinedAdmins = [
            [
                'name' => 'Mahmoud Khairy',
                'username' => 'mahmoud.khairy',
                'email' => 'mahmoud.khairy@mentmena.com',
                'password' => 'EgyptDemo#2026',
                'phone' => '+201117507344',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_code' => 'TEN006',
            ],

        ];

        foreach ($predefinedAdmins as $adminData) {
            $code = $adminData['tenant_code'] ?? null;
            unset($adminData['tenant_code']);
            $adminData['tenant_id'] = $code && isset($tenantIdByCode[$code])
                ? (int) $tenantIdByCode[$code]
                : (int) $tenants->first()->id;

            $this->createTenantAdmin($adminData);
        }
    }

    /**
     * One static tenant admin per Egyptian e-commerce corporate tenant.
     */
    private function createEgyptEcommerceAdmins(): int
    {
        $tenantIdByCode = Tenant::query()->pluck('id', 'code')->all();
        $created = 0;

        foreach (EgyptEcommerceCorporates::all() as $i => $corp) {
            if (! isset($tenantIdByCode[$corp['code']])) {
                $this->command->warn("Tenant {$corp['code']} missing for Egypt admin seed. Skipping.");

                continue;
            }

            $username = 'ta.'.Str::slug($corp['slug'], '.');

            $this->createTenantAdmin([
                'name' => $corp['admin_name'],
                'username' => $username,
                'email' => $username.'@'.$corp['domain'],
                'password' => 'EgyptDemo#2026',
                'phone' => EgyptEcommerceCorporates::seedPhone($i + 4, 51),
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_id' => (int) $tenantIdByCode[$corp['code']],
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Create additional random tenant admins
     */
    private function createRandomAdmins($tenants, $faker): void
    {
        $randomAdminsCount = 20; // Create 20 additional random admins

        for ($i = 0; $i < $randomAdminsCount; $i++) {
            $tenant = $tenants->random();

            $adminData = [
                'name' => $faker->name(),
                'username' => $faker->unique()->userName(),
                'email' => $faker->unique()->safeEmail(),
                'phone' => EgyptEcommerceCorporates::seedPhone($i + 100, 61),
                'tenant_id' => $tenant->id,
                'email_verified_at' => $faker->optional(0.8)->dateTimeBetween('-1 year', 'now'),
                'phone_verified_at' => $faker->optional(0.7)->dateTimeBetween('-1 year', 'now'),
                'password' => 'EgyptDemo#2026',
            ];

            $this->createTenantAdmin($adminData);
        }
    }

    /**
     * Create a single tenant admin
     */
    private function createTenantAdmin(array $adminData): void
    {
        $tenantId = (int) $adminData['tenant_id'];
        $roleId = TenantRole::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('permission_type', TenantRolePermissionType::ALL->value)
            ->value('id');

        if ($roleId === null) {
            throw new \RuntimeException("No tenant role found for tenant {$tenantId}.");
        }

        $adminData['role_id'] = (int) $roleId;

        $tenantAdmin = TenantAdmin::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'email' => $adminData['email'],
            ],
            array_merge($adminData, [
                'password' => $adminData['password'],
                'is_active' => 1,
                'blocked' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ])
        );

        $this->createWorkingHours($tenantAdmin);

        $this->command?->info("Created/Updated tenant admin: {$tenantAdmin->name} ({$tenantAdmin->email})");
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
