<?php

declare(strict_types=1);

namespace Modules\Core\App\Filters;

use EloquentFilter\ModelFilter;

class TagFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->where('name', 'like', "%$search%");
        });
    }

    public function isActive($value)
    {
        return $this->where('is_active', $value);
    }
}
