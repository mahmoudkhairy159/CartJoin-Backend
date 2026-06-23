<?php

declare(strict_types=1);

namespace Modules\Tax\App\Filters;

use EloquentFilter\ModelFilter;

class TaxExemptionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('tax_registration_number', "%$search%");
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function isActive($value)
    {
        return $this->where('is_active', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
