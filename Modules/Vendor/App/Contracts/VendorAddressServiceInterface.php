<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface VendorAddressServiceInterface extends BaseServiceInterface
{
    /**
     * List vendor addresses scoped to a single vendor (vendor portal).
     */
    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    );

    /**
     * Find a vendor address scoped to a vendor. Cross-vendor → null (404).
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []);

    /**
     * List vendor addresses scoped to a vendor AND a resolved, approved
     * tenant workspace (vendor portal dual-scoping).
     */
    public function listByVendorAndTenantId(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    );

    /**
     * Find a vendor address scoped to a vendor AND a resolved, approved
     * tenant workspace. Cross-vendor or cross-tenant → null (404).
     */
    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []);

    /**
     * List vendor addresses scoped to a tenant's marketplace (tenant surface).
     */
    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    );

    /**
     * Find a vendor address scoped to a tenant. Cross-tenant → null (404).
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []);

    /**
     * List a vendor's storefront-visible addresses for a resolved tenant
     * (vendor must be active + approved for the tenant).
     */
    public function listPublicByVendorForTenant(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    );

    /**
     * Find a single storefront-visible address by ID for a resolved tenant.
     */
    public function findOnePublicForTenant(int $id, int $tenantId, array $with = []);
}
