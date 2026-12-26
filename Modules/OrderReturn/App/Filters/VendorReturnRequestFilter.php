<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Filters;

use App\Support\ListDateRange;

final class VendorReturnRequestFilter extends ReturnRequestFilter
{
    public function search($search): static
    {
        if (! is_string($search) || trim($search) === '') {
            return $this;
        }

        $pattern = '%'.trim($search).'%';

        return $this->where(fn ($query) => $query->whereLike('return_number', $pattern)
            ->orWhereHas('order', fn ($order) => $order->whereLike('order_number', $pattern)));
    }

    public function dateRange($dates): static
    {
        ListDateRange::apply($this, $dates);

        return $this;
    }
}
