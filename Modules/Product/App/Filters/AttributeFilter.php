<?php

declare(strict_types=1);

namespace Modules\Product\App\Filters;

use EloquentFilter\ModelFilter;

class AttributeFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereTranslationLike('name', "%$search%")
                ->orWhereHas('attributeGroup', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%");
                })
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

    public function attributeGroupId($id)
    {
        return $this->where('attribute_group_id', $id);
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function isFilterable($value)
    {
        return $this->where('is_filterable', (bool) $value);
    }

    public function isRequired($value)
    {
        return $this->where('is_required', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
