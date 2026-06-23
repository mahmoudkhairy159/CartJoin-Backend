<?php

declare(strict_types=1);

namespace Modules\Cms\App\Filters;

use EloquentFilter\ModelFilter;

class NavigationMenuItemFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('label', "%$search%")
                ->orWhereLike('url', "%$search%")
                ->orWhereHas('navigationMenu', function ($q) use ($search) {
                    $q->whereLike('location', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                });
        });
    }

    public function navigationMenuId($id)
    {
        return $this->where('navigation_menu_id', $id);
    }

    public function parentId($id)
    {
        return $this->where('parent_id', $id);
    }

    public function isActive($value)
    {
        return $this->where('is_active', (bool) $value);
    }

    public function target($target)
    {
        return $this->where('target', $target);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
