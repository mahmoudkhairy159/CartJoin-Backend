<?php

declare(strict_types=1);

namespace Modules\Admin\App\Filters;

use EloquentFilter\ModelFilter;

class AdminsFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->where('name', 'LIKE', "%$search%")
                ->orWhere('username', 'LIKE', "%$search%")
                ->orWhere('phone', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%")
                ->orWhereHas('role', function ($query) use ($search) {
                    $query->where('name', 'LIKE', "%$search%");
                });
        });
    }

    public function roleId($roleId)
    {
        return $this->where('role_id', $roleId);
    }

    public function roleName($roleName)
    {
        return $this->whereHas('role', function ($query) use ($roleName) {
            $query->where('name', $roleName);
        });
    }

    public function isActive($isActive)
    {
        return $this->where('is_active', $isActive);
    }

    public function blocked($blocked)
    {
        return $this->where('blocked', $blocked);
    }
}
