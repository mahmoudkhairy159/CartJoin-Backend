<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * Seeds a handful of vendor admins against existing vendors. Each seeded admin
 * belongs to the first vendor, with the first role, and one of them is flagged
 * as the owner. Passwords are hashed via the model's mutator.
 */
class VendorAdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vendorIds = DB::table('vendors')->pluck('id');

        if ($vendorIds->isEmpty()) {
            $this->command->warn('No vendors found. Please seed vendors before vendor admins.');
            $this->seedStatistics('VendorAdminSeeder', [
                'Status' => 'skipped — no vendors',
            ]);

            return;
        }

        $roleId = VendorRole::value('id');

        $admins = [
            [
                'vendor_id' => $vendorIds->first(),
                'role_id' => $roleId,
                'name' => 'Vendor Owner',
                'email' => 'vendor.owner@example.com',
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 1,
            ],
            [
                'vendor_id' => $vendorIds->first(),
                'role_id' => $roleId,
                'name' => 'Vendor Staff',
                'email' => 'vendor.staff@example.com',
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 0,
            ],
        ];

        foreach ($admins as $admin) {
            VendorAdmin::withoutGlobalScopes()->updateOrCreate(
                ['email' => $admin['email']],
                $admin
            );
        }

        $this->seedStatistics('VendorAdminSeeder', [
            'Admins seeded' => count($admins),
            'Rows in vendor_admins' => VendorAdmin::withoutGlobalScopes()->count(),
        ]);
    }
}
