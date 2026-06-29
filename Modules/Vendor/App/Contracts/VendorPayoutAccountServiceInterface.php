<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Vendor\App\Models\VendorPayoutAccount;

interface VendorPayoutAccountServiceInterface extends BaseServiceInterface
{
    /**
     * Mark a payout account as verified (admin-only).
     *
     * @throws \Exception when the account is not found
     */
    public function verify(int $id): VendorPayoutAccount;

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
     * Create a payout account for a specific vendor (vendor_id forced from arg,
     * `is_verified` stripped — admin-only). Used by the vendor-portal surface.
     *
     * @throws \Exception on failure / duplicate (vendor_id, tenant_id)
     */
    public function createForVendor(array $data, int $vendorId): VendorPayoutAccount;

    /**
     * Update a payout account scoped to a vendor (tenant_id immutable).
     *
     * @throws \Exception
     */
    public function updateForVendor(array $data, int $id, int $vendorId): bool;

    /**
     * Delete a payout account scoped to a vendor.
     *
     * @throws \Exception
     */
    public function deleteForVendor(int $id, int $vendorId): bool;

    /**
     * Find a payout account scoped to a tenant (404 on cross-tenant).
     *
     * @throws \Exception
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): VendorPayoutAccount;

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
