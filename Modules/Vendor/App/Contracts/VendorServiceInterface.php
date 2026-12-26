<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Vendor\App\Enums\VendorExportJobType;

interface VendorServiceInterface extends BaseServiceInterface
{
    public function findBySlug(string $slug);

    public function toggleIsActive(int $id): bool;

    /**
     * List vendors visible on the storefront of a resolved tenant (active +
     * approved `tenant_vendors` relationship).
     */
    public function listApprovedForTenant(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        int $perPage = 15,
        array $withCount = []
    );

    /**
     * Find a vendor by ID scoped to the storefront of a resolved tenant.
     * Cross-tenant, unapproved, or inactive → not-found.
     */
    public function findOneApprovedForTenant(int $id, int $tenantId, array $with = []);

    /**
     * Find a vendor by slug scoped to the storefront of a resolved tenant.
     */
    public function findBySlugApprovedForTenant(string $slug, int $tenantId, array $with = []);

    // Export / import-preview job polling (PERF-001)
    public function showExportJob(string $publicId, ?int $requesterId, VendorExportJobType $expectedType = VendorExportJobType::EXPORT): array;

    public function downloadExportJob(string $publicId, ?int $requesterId): array;
}
