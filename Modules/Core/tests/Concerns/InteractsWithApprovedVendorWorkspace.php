<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Concerns;

use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

trait InteractsWithApprovedVendorWorkspace
{
    private int $approvedTenantId;

    private function vendorAdmin(array $permissions): VendorAdmin
    {
        $vendor = Vendor::create([
            'slug' => 'core-vendor-'.uniqid(),
            'email' => 'core-vendor-'.uniqid().'@example.test',
            'phone' => '+1'.random_int(1000000000, 1999999999),
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);

        $vendorAdmin = VendorAdmin::create([
            'vendor_id' => $vendor->id,
            'role_id' => $role->id,
            'name' => 'Core Vendor Admin',
            'email' => 'core-vendor-admin-'.uniqid().'@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $tenant = Tenant::create([
            'code' => 'CORE_'.strtoupper(substr(uniqid(), -8)),
            'email' => 'core-tenant-'.uniqid().'@example.test',
            'phone' => '+2'.random_int(1000000000, 1999999999),
            'is_active' => 1,
        ]);

        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        $this->approvedTenantId = $tenant->id;

        return $vendorAdmin;
    }

    private function approvedTenantHeader(): array
    {
        return ['X-Tenant-ID' => (string) $this->approvedTenantId];
    }
}
