<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Filters;

use EloquentFilter\ModelFilter;

class StorefrontPageFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('slug', "%$search%")
                ->orWhereTranslationLike('title', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function template($template)
    {
        return $this->where('template', $template);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function isPublished($value)
    {
        return $this->where('is_published', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
