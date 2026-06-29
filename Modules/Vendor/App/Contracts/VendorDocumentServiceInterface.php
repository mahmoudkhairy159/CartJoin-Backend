<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Vendor\App\Models\VendorDocument;

interface VendorDocumentServiceInterface extends BaseServiceInterface
{
    /**
     * Approve a pending document (admin-only).
     *
     * @throws \Exception when the document is not found
     */
    public function approve(int $id): VendorDocument;

    /**
     * Reject a document (admin-only).
     *
     * @throws \Exception when the document is not found
     */
    public function reject(int $id): VendorDocument;

    /**
     * Find a document scoped to a vendor (404 on cross-vendor).
     *
     * @throws \Exception when the document is not found / out of scope
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): VendorDocument;

    /**
     * List documents scoped to a vendor.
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
     * Create a document for a specific vendor (vendor_id forced from arg,
     * never the body). Used by the vendor-portal surface.
     *
     * @throws \Exception on failure
     */
    public function createForVendor(array $data, int $vendorId): VendorDocument;
}
