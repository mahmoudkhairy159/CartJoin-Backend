<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\Database\Seeders\VendorSeeder;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

class DemoAccountsSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Cartjoin@12345';

    public const VENDOR_EMAIL = 'demo.vendor@cartjoin.test';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $tenant = Tenant::query()->where('code', 'TEN001')->firstOrFail();
        $vendor = Vendor::query()->where('slug', VendorSeeder::DEMO_SLUG)->firstOrFail();
        $adminRole = Role::query()->whereTranslation('name', 'Super Admin', 'en')->firstOrFail();
        $tenantRole = TenantRole::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('permission_type', TenantRolePermissionType::ALL->value)
            ->firstOrFail();
        $vendorRole = VendorRole::withoutGlobalScopes()
            ->where('vendor_id', $vendor->id)
            ->where('permission_type', VendorRolePermissionType::ALL->value)
            ->firstOrFail();

        DB::transaction(function () use ($tenant, $vendor, $adminRole, $tenantRole, $vendorRole): void {
            Admin::query()->updateOrCreate(
                ['username' => 'demo.admin'],
                [
                    'name' => 'Demo Admin',
                    'email' => 'demo.admin@cartjoin.test',
                    'password' => self::DEMO_PASSWORD,
                    'phone' => '+201000000001',
                    'is_active' => 1,
                    'role_id' => $adminRole->id,
                ],
            );

            TenantAdmin::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'username' => 'demo.tenant'],
                [
                    'name' => 'Demo Tenant Admin',
                    'email' => 'demo.tenant@cartjoin.test',
                    'password' => self::DEMO_PASSWORD,
                    'phone' => '+201000000002',
                    'email_verified_at' => now(),
                    'phone_verified_at' => now(),
                    'role_id' => $tenantRole->id,
                ],
            );

            VendorAdmin::query()->updateOrCreate(
                ['email' => self::VENDOR_EMAIL],
                [
                    'name' => 'Demo Vendor Owner',
                    'phone' => '201000000003',
                    'password' => self::DEMO_PASSWORD,
                    'is_active' => 1,
                    'is_owner' => 1,
                    'vendor_id' => $vendor->id,
                    'role_id' => $vendorRole->id,
                ],
            );

            User::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'email' => 'demo.user@cartjoin.test'],
                [
                    'name' => 'Demo Customer',
                    'username' => 'demo.user',
                    'phone' => '+201000000004',
                    'normalized_phone' => '+201000000004',
                    'password' => self::DEMO_PASSWORD,
                    'is_active' => 1,
                    'blocked' => 0,
                    'verified_at' => now(),
                    'phone_verified_at' => now(),
                ],
            );
        });
    }
}
