<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface TenantRoleServiceInterface extends BaseServiceInterface
{
    public function getAllWithoutPagination(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Collection;
}
