<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;

/**
 * Seeds the single tenant↔vendor marketplace association:
 * TEN001 (Tawheed & Nour) ↔ tawheed-w-nour, APPROVED, home vendor.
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
        $vendor = Vendor::withoutGlobalScopes()->where('slug', VendorSeeder::DEMO_SLUG)->first();

        if ($tenant === null || $vendor === null) {
            $this->command->warn('TenantVendorSeeder: TEN001 or the demo vendor not found. Run TenantSeeder and VendorSeeder first.');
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
                'status' => TenantVendorStatus::APPROVED->value,
                'commission_percentage' => '12.00',
                'notes' => 'Launch partner — appliances & furnitureise catalog approved for Northstar Marketplace.',
                'approved_by_id' => null,
                'approved_by_type' => TenantVendorActorType::SYSTEM->value,
                'approved_at' => Carbon::now('UTC')->subDays((((int) $tenant->id + (int) $vendor->id) % 180) + 30),
                'first_approved_by_id' => null,
                'first_approved_by_type' => TenantVendorActorType::SYSTEM->value,
                'first_approved_at' => Carbon::now('UTC')->subDays((((int) $tenant->id + (int) $vendor->id) % 180) + 30),
            ]
        );

        $this->seedStatistics('TenantVendorSeeder', [
            'Associations defined' => 1,
            'Rows in tenant_vendors' => TenantVendor::query()->count(),
            'Approved links' => TenantVendor::query()->where('status', TenantVendorStatus::APPROVED->value)->count(),
        ]);
    }
}
