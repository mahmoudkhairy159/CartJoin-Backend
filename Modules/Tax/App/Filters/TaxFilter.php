<?php

declare(strict_types=1);

namespace Modules\Tax\App\Filters;

use EloquentFilter\ModelFilter;

class TaxFilter extends ModelFilter
{
    /**
     * Free-text search across the translated name and the tax code.
     */
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('name', "%$search%")
                ->orWhere('code', 'LIKE', "%$search%");
        });
    }

    public function code($code)
    {
        return $this->where(function ($q) use ($code) {
            return $q->where('code', $code);
        });
    }

    public function name($name)
    {
        return $this->where(function ($q) use ($name) {
            return $q->whereTranslationLike('name', "%$name%");
        });
    }

    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', $tenantId);
    }

    public function countryId($countryId)
    {
        return $this->where(function ($q) use ($countryId) {
            return $q->where('country_id', $countryId);
        });
    }

    public function isActive($value)
    {
        return $this->where('is_active', (int) $value);
    }

    public function dateRange($dates)
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
