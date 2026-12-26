<?php

declare(strict_types=1);

namespace Modules\Seo\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class SeoMetaOverrideFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('title', "%$search%")
                ->orWhereLike('canonical_url', "%$search%")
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

    public function entityType($type)
    {
        return $this->where('entity_type', $type);
    }

    public function entityId($id)
    {
        return $this->where('entity_id', $id);
    }

    public function noindex($value)
    {
        return $this->where('noindex', filter_var($value, FILTER_VALIDATE_BOOLEAN));
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
