<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use Modules\Admin\App\Models\Role;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class RoleRepository extends CustomBaseRepository
{
    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return Role::class;
    }

    /**
     * Find role by name
     */
    public function findByName(string $name): ?Role
    {
        return $this->findWhere(['name' => $name])->first();
    }
}
