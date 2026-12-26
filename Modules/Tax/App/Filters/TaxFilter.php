<?php

declare(strict_types=1);

namespace Modules\Tax\App\Filters;

use App\Support\ListDateRange;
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
                ->orWhereLike('code', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                })
                ->orWhereHas('country', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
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
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
