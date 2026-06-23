<?php

declare(strict_types=1);

namespace Modules\Product\App\Filters;

use EloquentFilter\ModelFilter;

class AttributeGroupFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('name', "%$search%");
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
