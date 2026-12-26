<?php

declare(strict_types=1);

namespace Modules\Category\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface CategoryRepositoryInterface extends CrudRepositoryInterface
{
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model;

    public function toggleIsActive(int $id, ?int $tenantId = null): bool;

    public function listForDropdown(array $filters = [], ?int $perPage = null): LengthAwarePaginator;

    public function getTree(int $tenantId, bool $activeOnly = true, ?int $parentId = null, int $perPage = 20): LengthAwarePaginator;
}
