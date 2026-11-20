<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Vendor\App\Models\VendorPayoutAccount;

interface VendorPayoutAccountServiceInterface extends BaseServiceInterface
{
    /**
     * Verify the reviewed destination revision (admin-only).
     *
     * @throws \Exception when the account is not found
     */
    public function verify(int $id, int $destinationRevision, string $evidenceReference, int $verifiedById): VendorPayoutAccount;

    /**
     * Remove verification from a payout account (admin-only).
     *
     * @throws \Exception when the account is not found
     */
    public function unverify(int $id): VendorPayoutAccount;

    /**
     * Find a payout account scoped to a vendor (404 on cross-vendor).
     *
     * @throws \Exception
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): VendorPayoutAccount;

    /**
     * Find a payout account dual-scoped to a vendor AND a resolved tenant
     * workspace (Constitution Principle IV). Returns 404-on-miss for a payout
     * account whose tenant is not the active workspace, even with the same
     * vendor_id.
     *
     * @throws \Exception
     */
    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): VendorPayoutAccount;

    /**
     * List payout accounts scoped to a vendor.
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
    ): LengthAwarePaginator;

    /**
     * List payout accounts dual-scoped to a vendor AND a resolved tenant
     * workspace (Constitution Principle IV).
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
    ): LengthAwarePaginator;

    /**
     * Create a payout account for a specific vendor + resolved tenant workspace
     * (vendor_id and tenant_id forced from auth/resolved context, never the
     * body — Principle I/IV; `is_verified` stripped — admin-only). Used by the
     * vendor-portal surface.
     *
     * @throws \Exception on failure / duplicate (vendor_id, tenant_id)
     */
    public function createForVendor(array $data, int $vendorId, int $tenantId): VendorPayoutAccount;

    /**
     * Update a payout account dual-scoped to a vendor AND resolved tenant
     * workspace (tenant_id immutable; `is_verified` stripped — admin-only).
     *
     * @throws \Exception
     */
    public function updateForVendor(array $data, int $id, int $vendorId, int $tenantId): bool;

    /**
     * Delete a payout account dual-scoped to a vendor AND resolved tenant workspace.
     *
     * @throws \Exception
     */
    public function deleteForVendor(int $id, int $vendorId, int $tenantId): bool;

    /**
     * Find a payout account scoped to a tenant (404 on cross-tenant).
     *
     * @throws \Exception
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): VendorPayoutAccount;

    /**
     * Lock the tenant-scoped account within the caller's transaction.
     */
    public function lockOneByTenantId(int $tenantId, int $id): VendorPayoutAccount;

    /**
     * List payout accounts scoped to a tenant.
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
    ): LengthAwarePaginator;
}
