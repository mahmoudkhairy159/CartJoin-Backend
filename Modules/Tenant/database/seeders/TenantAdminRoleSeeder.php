<?php

namespace Modules\Tenant\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\TenantRole;

class TenantAdminRoleSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get all tenant IDs
        $tenantIds = DB::table('tenants')->pluck('id');

        if ($tenantIds->isEmpty()) {
            $this->command->warn('No tenants found. Please run TenantSeeder first.');
            $this->seedStatistics('TenantAdminRoleSeeder', [
                'Status' => 'skipped — no tenants',
            ]);

            return;
        }

        // Define roles with translations
        $roles = [

            [
                'name_en' => 'Supervisor',
                'name_ar' => 'مشرف',
                'description_en' => 'Supervisor with team leadership and task oversight',
                'description_ar' => 'مشرف مع صلاحيات قيادة الفريق والإشراف على تنفيذ المهام',
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
                'permissions' => null,
            ],
        ];

            foreach ($roles as $roleData) {
                // Temporarily disable global scopes for seeding
                $role = TenantRole::withoutGlobalScopes()->firstOrCreate([
                    'permission_type' => $roleData['permission_type'],
                ], [
                    'permission_type' => $roleData['permission_type'],
                    'permissions' => $roleData['permissions'] ? json_encode($roleData['permissions']) : null,
                ]);

                // Create English translation
                $role->translateOrNew('en')->name = $roleData['name_en'];
                $role->translateOrNew('en')->description = $roleData['description_en'];

                // Create Arabic translation
                $role->translateOrNew('ar')->name = $roleData['name_ar'];
                $role->translateOrNew('ar')->description = $roleData['description_ar'];

                $role->save();
            }


        $this->seedStatistics('TenantAdminRoleSeeder', [
            'Role templates seeded' => count($roles),
            'Rows in tenant_roles' => TenantRole::withoutGlobalScopes()->count(),
        ]);
    }
}
