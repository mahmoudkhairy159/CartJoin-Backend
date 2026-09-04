<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;

class InventoryMovementFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('reason', "%$search%")
                ->orWhereHas('location', function ($q) use ($search) {
                    $q->whereLike('code', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    public function locationId($id)
    {
        return $this->where('location_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
