<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface VendorRoleServiceInterface extends BaseServiceInterface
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
