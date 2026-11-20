<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Enums\Tenancy\Surface;
use App\Services\Tenancy\TenantStatusPolicy;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class SuspendedTenantSurfaceTest extends TestCase
{
    public function test_suspended_tenant_is_refused_on_every_non_allowlisted_surface(): void
    {
        $tenant = new Tenant(['is_active' => 0]);
        $policy = app(TenantStatusPolicy::class);

        self::assertFalse($policy->allows($tenant, Surface::STOREFRONT_PUBLIC, 'user-api.catalogue.index'));
        self::assertFalse($policy->allows($tenant, Surface::CUSTOMER, 'user-api.orders.index'));
        self::assertFalse($policy->allows($tenant, Surface::VENDOR_ADMIN, 'vendor-api.orders.index'));
        self::assertFalse($policy->allows($tenant, Surface::TENANT_ADMIN, 'tenant-api.products.index'));
        self::assertTrue($policy->allows($tenant, Surface::TENANT_ADMIN, 'tenant-api.tenants.suspension-state'));
    }
}
