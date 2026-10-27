<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Tenant\App\Models\Tenant;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;

/**
 * Seeds the single tenant↔vendor marketplace association:
 * TEN001 (Northstar Marketplace) ↔ nile-supplies, APPROVED, home vendor.
 *
 * Requires TenantSeeder and VendorSeeder to have run first.
 */
class TenantVendorSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->where('code', 'TEN001')->first();

        /** @var Vendor|null $vendor */
        $vendor = Vendor::withoutGlobalScopes()->where('slug', 'nile-supplies')->first();

        if ($tenant === null || $vendor === null) {
            $this->command->warn('TenantVendorSeeder: TEN001 or nile-supplies not found. Run TenantSeeder and VendorSeeder first.');
            $this->seedStatistics('TenantVendorSeeder', [
                'Status' => 'skipped — missing tenant or vendor',
            ]);

            return;
        }

        TenantVendor::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'vendor_id' => $vendor->id,
            ],
            [
                'status' => TenantVendorStatus::APPROVED,
                'commission_percentage' => '12.00',
                'notes' => 'Launch partner — general merchandise catalog approved for Northstar Marketplace.',
                'is_home' => true,
            ]
        );

        $this->seedStatistics('TenantVendorSeeder', [
            'Associations defined' => 1,
            'Rows in tenant_vendors' => TenantVendor::query()->count(),
            'Approved links' => TenantVendor::query()->where('status', TenantVendorStatus::APPROVED->value)->count(),
        ]);
    }
}
