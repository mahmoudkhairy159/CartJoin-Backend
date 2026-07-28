<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * Seeds a default "all permissions" role for each existing vendor.
 *
 * Since `specs/031-vendor-admin-audit` (REQ-031-002), `vendor_roles` is
 * vendor-scoped (`vendor_id` is NOT NULL), so a role can no longer be created
 * without an owning vendor. This seeder creates one full-access role per vendor
 * (the role the `VendorAdminSeeder` then assigns to the seeded owner/staff).
 * Vendor roles have no translations table — only permission_type + permissions.
 */
class VendorAdminRoleSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vendorIds = DB::table('vendors')->pluck('id');

        if ($vendorIds->isEmpty()) {
            $this->command->warn('No vendors found. Please seed vendors before vendor roles.');
            $this->seedStatistics('VendorAdminRoleSeeder', [
                'Status' => 'skipped — no vendors',
            ]);

            return;
        }

        $seeded = 0;
        foreach ($vendorIds as $vendorId) {
            VendorRole::withoutGlobalScopes()->firstOrCreate([
                'vendor_id' => $vendorId,
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
            ], [
                'vendor_id' => $vendorId,
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
                'permissions' => null,
            ]);
            $seeded++;
        }

        $this->seedStatistics('VendorAdminRoleSeeder', [
            'Roles seeded' => $seeded,
            'Rows in vendor_roles' => VendorRole::withoutGlobalScopes()->count(),
        ]);
    }
}
