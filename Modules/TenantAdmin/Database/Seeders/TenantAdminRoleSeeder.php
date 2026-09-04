<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Models\TenantRole;

class TenantAdminRoleSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     *
     * REQ-028-001: roles are tenant-scoped, so every tenant gets its own copy
     * of each seeded role template (no shared/global rows).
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

        // Define role templates with translations — one copy per tenant below.
        $roles = [

            [
                'name_en' => 'Supervisor',
                'name_ar' => 'مشرف',
                'description_en' => 'Supervisor with team leadership and task oversight',
                'description_ar' => 'مشرف مع صلاحيات قيادة الفريق والإشراف على تنفيذ المهام',
                'permission_type' => TenantRolePermissionType::ALL,
                'permissions' => null,
            ],
        ];

        foreach ($roles as $roleData) {
            foreach ($tenantIds as $tenantId) {
                $role = TenantRole::withoutGlobalScopes()->firstOrCreate([
                    'tenant_id' => $tenantId,
                    'permission_type' => $roleData['permission_type'],
                ], [
                    'tenant_id' => $tenantId,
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
        }

        $this->seedStatistics('TenantAdminRoleSeeder', [
            'Role templates seeded' => count($roles),
            'Rows in tenant_roles' => TenantRole::withoutGlobalScopes()->count(),
        ]);
    }
}
