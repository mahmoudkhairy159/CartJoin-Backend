<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Filters;

use EloquentFilter\ModelFilter;

class StorefrontMenuFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('handle', "%$search%")
                ->orWhereLike('name', "%$search%");
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function handle($handle)
    {
        return $this->where('handle', $handle);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
