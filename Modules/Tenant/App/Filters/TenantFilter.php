<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;

class TenantFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereLike('code', "%$search%")
                ->orWhereLike('email', "%$search%")
                ->orWhereLike('phone', "%$search%");
        });
    }

    public function isActive($value)
    {
        return $this->where('is_active', $value);
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }
}
