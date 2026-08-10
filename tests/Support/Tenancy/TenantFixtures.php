<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;

final class TenantFixtures
{
    /**
     * @return array{tenant: Tenant, otherTenant: Tenant}
     */
    public static function activePair(): array
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $otherTenant = Tenant::factory()->create(['is_active' => 1]);

        return compact('tenant', 'otherTenant');
    }

    /**
     * @return array{
     *     vendor: Vendor,
     *     tenant: Tenant,
     *     otherTenant: Tenant,
     *     pendingTenant: Tenant,
     *     rejectedTenant: Tenant
     * }
     */
    public static function vendorWorkspaceMatrix(): array
    {
        ['tenant' => $tenant, 'otherTenant' => $otherTenant] = self::activePair();
        $pendingTenant = Tenant::factory()->create(['is_active' => 1]);
        $rejectedTenant = Tenant::factory()->create(['is_active' => 1]);
        $vendor = Vendor::factory()->create(['is_active' => 1]);

        foreach ([
            $tenant->getKey() => TenantVendorStatus::APPROVED,
            $otherTenant->getKey() => TenantVendorStatus::APPROVED,
            $pendingTenant->getKey() => TenantVendorStatus::PENDING,
            $rejectedTenant->getKey() => TenantVendorStatus::REJECTED,
        ] as $tenantId => $status) {
            TenantVendor::query()->create([
                'tenant_id' => $tenantId,
                'vendor_id' => $vendor->getKey(),
                'status' => $status,
                'commission_percentage' => '0.00',
            ]);
        }

        return compact('vendor', 'tenant', 'otherTenant', 'pendingTenant', 'rejectedTenant');
    }
}
