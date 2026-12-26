<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class VendorFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('email', "%$search%")
                ->orWhereLike('phone', "%$search%")
                ->orWhereLike('slug', "%$search%")
                ->orWhereLike('website', "%$search%")
                ->orWhereTranslationLike('name', "%$search%");
        });
    }

    public function isActive($isActive)
    {
        return $this->where('is_active', $isActive);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
