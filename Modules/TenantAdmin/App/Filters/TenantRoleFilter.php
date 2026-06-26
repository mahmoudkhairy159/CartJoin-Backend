<?php

namespace Modules\TenantAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class TenantRoleFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->whereHas('translations', function ($q) use ($search) {
            $q->where('name', 'LIKE', "%$search%");
        });
    }
}
