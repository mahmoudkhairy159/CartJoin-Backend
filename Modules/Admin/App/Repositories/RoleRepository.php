<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use App\Repositories\CustomBaseRepository;
use Modules\Admin\App\Models\Role;

class RoleRepository extends CustomBaseRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model(): string
    {
        return Role::class;
    }

    /**
     * Find role by name
     *
     * @param string $name
     * @return Role|null
     */
    public function findByName(string $name): ?Role
    {
        return $this->findWhere(['name' => $name])->first();
    }
}
