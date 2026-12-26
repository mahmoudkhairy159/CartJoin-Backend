<?php

declare(strict_types=1);

namespace Modules\Seo\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class SeoRedirectFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('from_path', "%$search%")
                ->orWhereLike('to_path', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function isActive($value)
    {
        $active = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $active === null ? $this : $this->where('is_active', $active ? 1 : 0);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
