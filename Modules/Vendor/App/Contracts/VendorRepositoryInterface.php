<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Vendor\App\Models\Vendor;

interface VendorRepositoryInterface extends CrudRepositoryInterface
{
    public function existsById(int $id): bool;

    public function isActive(int $id): bool;

    public function lockById(int $id): Vendor;

    public function hasRetainedBusinessRecords(int $id): bool;

    public function findBySlug(string $slug): ?Vendor;

    public function listApprovedForTenant(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = []
    ): Builder;

    public function findApprovedForTenant(int $id, int $tenantId, array $with = []): ?Vendor;

    public function findApprovedBySlugForTenant(string $slug, int $tenantId, array $with = []): ?Vendor;

    public function getVendorsCountForExport(array $filters = []): int;

    public function toggleIsActive(int $id): bool;
}
