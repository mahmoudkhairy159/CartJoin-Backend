<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;

class InventoryLocationFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('name', "%$search%");
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function branchId($id)
    {
        return $this->where('branch_id', $id);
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
