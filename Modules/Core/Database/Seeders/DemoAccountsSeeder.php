<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Admin\App\Models\Admin;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

/**
 * Demo accounts for public README testers (guests trying the system).
 *
 * Password for every demo identity: Cartjoin@12345 (satisfies all guards'
 * password policies: upper + lower + digit + symbol, min 8).
 *
 * Identities intentionally mirror the shape of the real seeded data so the
 * demo accounts exercise the same login paths (identity = username OR email).
 */
class DemoAccountsSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Cartjoin@12345';

    public function run(): void
    {
        // Models hash passwords via set PasswordAttribute mutators — pass plaintext.
        $password = self::DEMO_PASSWORD;

        // ---- Admin guard ----
        Admin::query()->firstOrCreate(
            ['username' => 'demo.admin'],
            [
                'name' => 'Demo Admin',
                'email' => 'demo.admin@cartjoin.test',
                'password' => $password,
                'phone' => '+201000000001',
                'is_active' => 1,
                'role_id' => \Modules\Admin\App\Models\Role::query()
                    ->whereTranslation('name', 'Super Admin', 'en')->value('id'),
            ]
        );

        // ---- TenantAdmin guard (TEN001) ----
        $tenantId = \Modules\Tenant\App\Models\Tenant::query()->where('code', 'TEN001')->value('id')
            ?? \Modules\Tenant\App\Models\Tenant::query()->value('id');

        if ($tenantId !== null) {
            $tenantRoleId = \Modules\TenantAdmin\App\Models\TenantRole::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', (int) $tenantId)
                ->where('permission_type', \Modules\TenantAdmin\App\Enums\TenantRolePermissionType::ALL->value)
                ->value('id');

            TenantAdmin::query()->firstOrCreate(
                ['username' => 'demo.tenant'],
                [
                    'name' => 'Demo Tenant Admin',
                    'email' => 'demo.tenant@cartjoin.test',
                    'password' => $password,
                    'phone' => '+201000000002',
                    'email_verified_at' => now(),
                    'phone_verified_at' => now(),
                    'tenant_id' => (int) $tenantId,
                    'role_id' => $tenantRoleId,
                ]
            );
        }

        // ---- Vendor guard (owner role on first vendor) ----
        $vendor = \Modules\Vendor\App\Models\Vendor::query()->first();

        if ($vendor !== null) {
            $ownerRoleId = \Modules\VendorAdmin\App\Models\VendorRole::query()
                ->whereTranslation('name', 'Vendor Owner', 'en')->value('id');

            VendorAdmin::query()->firstOrCreate(
                ['email' => 'demo.vendor@cartjoin.test'],
                [
                    'name' => 'Demo Vendor Owner',
                    'password' => $password,
                    'is_active' => 1,
                    'is_owner' => 1,
                    'vendor_id' => (int) $vendor->id,
                    'role_id' => $ownerRoleId,
                ]
            );
        }

        // ---- User (customer) guard (TEN001) ----
        User::query()->firstOrCreate(
            [
                'tenant_id' => (int) $tenantId,
                'email' => 'demo.user@cartjoin.test',
            ],
            [
                'name' => 'Demo Customer',
                'username' => 'demo.user',
                'phone' => '+201000000004',
                'normalized_phone' => '+201000000004',
                'password' => $password,
                'is_active' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'phone_verified_at' => now(),
                'tenant_id' => (int) $tenantId,
            ]
        );
    }
}
