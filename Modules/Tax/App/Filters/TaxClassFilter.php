<?php

declare(strict_types=1);

namespace Modules\Tax\App\Filters;

use EloquentFilter\ModelFilter;

class TaxClassFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('name', "%$search%");
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function isDefault($value)
    {
        return $this->where('is_default', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
