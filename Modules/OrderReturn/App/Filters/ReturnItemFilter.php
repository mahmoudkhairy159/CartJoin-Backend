<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Filters;

use EloquentFilter\ModelFilter;

class ReturnItemFilter extends ModelFilter
{
    public function returnRequestId($id)
    {
        return $this->where('return_request_id', $id);
    }

    public function orderItemId($id)
    {
        return $this->where('order_item_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    public function condition($condition)
    {
        return $this->where('condition', $condition);
    }

    public function restock($value)
    {
        return $this->where('restock', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
