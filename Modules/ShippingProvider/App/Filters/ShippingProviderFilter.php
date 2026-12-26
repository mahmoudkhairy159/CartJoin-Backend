<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ShippingProviderFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('code', "%$search%")
                ->orWhereLike('name', "%$search%");
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function supportsLabels($value)
    {
        return $this->where('supports_labels', (bool) $value);
    }

    public function supportsTracking($value)
    {
        return $this->where('supports_tracking', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
