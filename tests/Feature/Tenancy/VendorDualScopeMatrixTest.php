<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\Support\Tenancy\TenantTestCase;

final class VendorDualScopeMatrixTest extends TenantTestCase
{
    public function test_only_the_exact_approved_vendor_workspace_pair_is_visible(): void
    {
        $suspendedTenant = Tenant::factory()->create(['is_active' => 1]);
        TenantVendor::query()->create([
            'tenant_id' => $suspendedTenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::SUSPENDED,
            'commission_percentage' => '0.00',
        ]);
        $otherVendor = Vendor::factory()->create(['is_active' => 1]);

        $middleware = new class extends ResolveVendorTenantMiddleware
        {
            public function approved(int $vendorId, int $tenantId): bool
            {
                return $this->hasApprovedRelationship($vendorId, $tenantId);
            }
        };

        self::assertTrue($middleware->approved((int) $this->vendor->id, (int) $this->tenant->id));
        self::assertFalse($middleware->approved((int) $this->vendor->id, (int) $this->pendingTenant->id));
        self::assertFalse($middleware->approved((int) $this->vendor->id, (int) $this->rejectedTenant->id));
        self::assertFalse($middleware->approved((int) $this->vendor->id, (int) $suspendedTenant->id));
        self::assertFalse($middleware->approved((int) $otherVendor->id, (int) $this->tenant->id));
    }
}
