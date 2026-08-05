<?php

declare(strict_types=1);

namespace Modules\Commission\App\Filters;

use EloquentFilter\ModelFilter;

class OrderItemCommissionFilter extends ModelFilter
{
    public $relations = [];

    public function tenantId($id)
    {
        return $this->where('tenant_id', (int) $id);
    }

    public function orderId($id)
    {
        return $this->where('order_id', (int) $id);
    }

    public function orderItemId($id)
    {
        return $this->where('order_item_id', (int) $id);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', (int) $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', (int) $id);
    }

    public function status($status)
    {
        return $this->where('status', (int) $status);
    }

    public function resolutionSource($source)
    {
        return $this->where('resolution_source', $source);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('commission_amount', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
