<?php

declare(strict_types=1);

namespace Modules\Category\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface CategoryServiceInterface extends BaseServiceInterface
{
    public function toggleIsActive(int $id): bool;

    /**
     * Build a nested category tree scoped to the given tenant.
     *
     * @return mixed
     */
    public function getTree(int $tenantId, bool $activeOnly = true);
}
