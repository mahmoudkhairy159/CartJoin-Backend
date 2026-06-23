<?php

declare(strict_types=1);

namespace Modules\Tax\App\Filters;

use EloquentFilter\ModelFilter;

class TaxRateFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('name', "%$search%");
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function taxZoneId($id)
    {
        return $this->where('tax_zone_id', $id);
    }

    public function taxClassId($id)
    {
        return $this->where('tax_class_id', $id);
    }

    public function rateRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('rate', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
