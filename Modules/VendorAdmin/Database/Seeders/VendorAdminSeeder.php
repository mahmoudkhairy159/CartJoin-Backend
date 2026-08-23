<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Database\Seeders\Data\EgyptEcommerceCorporates;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * Seeds vendor admins against existing vendors. Legacy admins stay on the first
 * vendor; Egypt e-commerce admins map 1:1 to the 50 Egyptian vendor orgs.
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

        $admins = array_merge($this->legacyAdmins($vendorIds->first(), $roleId), $this->egyptEcommerceAdmins($roleId));

        foreach ($admins as $admin) {
            VendorAdmin::withoutGlobalScopes()->updateOrCreate(
                ['email' => $admin['email']],
                $admin
            );
        }

        $this->seedStatistics('VendorAdminSeeder', [
            'Admins seeded' => count($admins),
            'Legacy admins' => 2,
            'Egypt e-commerce vendor admins' => 50,
            'Rows in vendor_admins' => VendorAdmin::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function legacyAdmins(mixed $firstVendorId, mixed $roleId): array
    {
        return [
            [
                'vendor_id' => $firstVendorId,
                'role_id' => $roleId,
                'name' => 'Vendor Owner',
                'email' => 'vendor.owner@example.com',
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 1,
            ],
            [
                'vendor_id' => $firstVendorId,
                'role_id' => $roleId,
                'name' => 'Vendor Staff',
                'email' => 'vendor.staff@example.com',
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 0,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function egyptEcommerceAdmins(mixed $roleId): array
    {
        $admins = [];
        $vendorsByEmail = Vendor::withoutGlobalScopes()
            ->get(['id', 'email'])
            ->keyBy('email');

        foreach (EgyptEcommerceCorporates::all() as $corp) {
            $vendorEmail = 'vendor@'.$corp['domain'];
            $vendor = $vendorsByEmail->get($vendorEmail);

            if ($vendor === null) {
                $this->command?->warn("Vendor missing for {$vendorEmail}. Skipping vendor admin.");

                continue;
            }

            $admins[] = [
                'vendor_id' => $vendor->id,
                'role_id' => $roleId,
                'name' => $corp['owner_name'],
                'email' => 'va.'.Str::slug($corp['slug'], '.').'@'.$corp['domain'],
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 1,
            ];
        }

        return $admins;
    }
}
