<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Modules\Admin\App\Models\Role;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface RoleRepositoryInterface extends CrudRepositoryInterface
{
    public function assignmentCount(Role $role): int;

    public function requireRole(int $id): Role;
}
