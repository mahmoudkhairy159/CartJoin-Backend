<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Models\WorkingHourSlot;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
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

        $this->seedStatistics('TenantAdminSeeder', [
            'Predefined admins in seeder' => 1,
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
                'tenant_code' => 'TEN001',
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
