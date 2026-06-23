<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Filters;

use EloquentFilter\ModelFilter;

class StorefrontMenuItemFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('label', "%$search%")
                ->orWhereLike('url', "%$search%");
        });
    }

    public function storefrontMenuId($id)
    {
        return $this->where('storefront_menu_id', $id);
    }

    public function parentId($id)
    {
        return $this->where('parent_id', $id);
    }

    public function target($target)
    {
        return $this->where('target', $target);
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
