<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ShipmentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('carrier', "%$search%")
                ->orWhereLike('tracking_number', "%$search%")
                ->orWhereHas('order', function ($q) use ($search) {
                    $q->whereLike('order_number', "%$search%");
                })
                ->orWhereHas('vendor', function ($q) use ($search) {
                    $q->whereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%")
                        ->orWhereLike('slug', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('shippingMethod', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('carrier', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function orderId($id)
    {
        return $this->where('order_id', $id);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function attentionOnly($enabled): static
    {
        if (in_array($enabled, [true, 1, '1', 'true'], true)) {
            $this->whereHas('deliveryException', fn ($query) => $query->whereNull('cleared_at')->whereNull('resolved_at'));
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
