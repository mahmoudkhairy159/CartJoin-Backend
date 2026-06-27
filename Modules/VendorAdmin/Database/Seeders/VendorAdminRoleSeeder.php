<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * Seeds the default global vendor roles.
 *
 * Unlike tenant roles, vendor roles are NOT tenant-scoped and have no
 * translations table — only permission_type + permissions JSON.
 */
class VendorAdminRoleSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            [
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
                'permissions' => null,
            ],
        ];

        foreach ($roles as $roleData) {
            VendorRole::withoutGlobalScopes()->firstOrCreate([
                'permission_type' => $roleData['permission_type'],
            ], [
                'permission_type' => $roleData['permission_type'],
                'permissions' => $roleData['permissions'] ? json_encode($roleData['permissions']) : null,
            ]);
        }

        $this->seedStatistics('VendorAdminRoleSeeder', [
            'Role templates seeded' => count($roles),
            'Rows in vendor_roles' => VendorRole::withoutGlobalScopes()->count(),
        ]);
    }
}
