<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use Modules\Admin\App\Contracts\RoleRepositoryInterface;
use Modules\Admin\App\Models\Role;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class RoleRepository extends CustomBaseRepository implements RoleRepositoryInterface
{
    public function assignmentCount(Role $role): int
    {
        return $role->admins()->count();
    }

    /**
     * Specify Model class name.
     */
    public function model(): string
    {
        return Role::class;
    }

    public function requireRole(int $id): Role
    {
        return Role::query()->findOrFail($id);
    }
}
