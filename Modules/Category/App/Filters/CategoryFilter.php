<?php

declare(strict_types=1);

namespace Modules\Category\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class CategoryFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereHas('parent', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%");
                });
        });
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function parentId($id): static
    {
        return $this->where('parent_id', $id);
    }

    public function excludeSubtreeId($id): static
    {
        $id = filter_var($id, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this;
        }

        return $this->whereRaw(<<<'SQL'
            categories.id NOT IN (
                WITH RECURSIVE descendants (id, tenant_id) AS (
                    SELECT id, tenant_id FROM categories WHERE id = ?
                    UNION
                    SELECT child.id, child.tenant_id FROM categories AS child
                    JOIN descendants ON child.parent_id = descendants.id AND child.tenant_id = descendants.tenant_id
                )
                SELECT id FROM descendants
            )
            SQL, [$id]);
    }

    public function isActive($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function active($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function status($status): static
    {
        return $this->where('is_active', $status);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
