<?php

declare(strict_types=1);

namespace Modules\Brand\App\Filters;

use EloquentFilter\ModelFilter;

class BrandFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('website_url', "%$search%")
                ->orWhereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function websiteUrl($url): static
    {
        return $this->where('website_url', 'LIKE', "%$url%");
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
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
