<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Vendor\App\Models\TenantVendor;

interface TenantVendorServiceInterface extends BaseServiceInterface
{
    /**
     * Approve a vendor onto a tenant's marketplace.
     */
    public function approve(int $id, ?int $approverId = null);

    /**
     * Suspend a previously approved vendor.
     */
    public function suspend(int $id);

    /**
     * Reject a pending vendor application.
     */
    public function reject(int $id);

    /**
     * Reset a vendor application back to pending.
     */
    public function markPending(int $id);

    /**
     * Update the commission percentage for a tenant-vendor association.
     */
    public function updateCommission(int $id, string $commissionPercentage);

    /**
     * Find a tenant-vendor association scoped to a tenant (404 on cross-tenant).
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []);

    /**
     * List tenant-vendor associations scoped to a tenant.
     *
     * `with` and `perPage` are exposed as named-callable parameters so the
     * tenant controller can call listByTenantId($id, $filters, with: [...], perPage: $n).
     */
    public function listByTenantId(int $tenantId, array $filters = [], array $with = [], array $selected = [], array $withCount = [], ?string $sortBy = null, string $sortDirection = 'desc', ?int $perPage = null);

    /**
     * List the `approved` tenant-vendor associations for a single vendor
     * (vendor-portal tenant-workspace discovery — never leaks pending/
     * suspended/rejected rows).
     */
    public function listApprovedByVendorId(int $vendorId, int $perPage): LengthAwarePaginator;

    public function findApprovedWorkspace(int $vendorId, int $tenantId): ?TenantVendor;
}
