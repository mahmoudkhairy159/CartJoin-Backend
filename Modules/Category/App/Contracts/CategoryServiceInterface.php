<?php

declare(strict_types=1);

namespace Modules\Category\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface CategoryServiceInterface extends BaseServiceInterface
{
    public function toggleIsActive(int $id, ?int $tenantId = null): bool;

    /**
     * Build a nested category tree scoped to the given tenant.
     *
     * @return mixed
     */
    public function getTree(int $tenantId, bool $activeOnly = true, ?int $parentId = null, int $perPage = 20, bool $paginate = true);

    /**
     * Find a single category scoped to a specific tenant.
     *
     * Cross-tenant requests throw ModelNotFoundException (→ 404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model;

    /**
     * Lightweight dropdown list with translations eager-loaded.
     *
     * @return mixed
     */
    public function listForDropdown(array $filters = [], ?int $perPage = null);
}
