<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface RoleServiceInterface extends BaseServiceInterface
{
    /**
     * Get all roles with filters (no pagination).
     */
    public function getAllWithoutPagination(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Collection;

}
