<?php

declare(strict_types=1);

namespace Modules\Commission\App\Filters;

use EloquentFilter\ModelFilter;

class CommissionAdjustmentFilter extends ModelFilter
{
    public $relations = [];

    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('reason', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', (int) $id);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', (int) $id);
    }

    public function orderId($id)
    {
        return $this->where('order_id', (int) $id);
    }

    public function orderItemId($id)
    {
        return $this->where('order_item_id', (int) $id);
    }

    public function refundId($id)
    {
        return $this->where('refund_id', (int) $id);
    }

    public function orderItemCommissionId($id)
    {
        return $this->where('order_item_commission_id', (int) $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', (int) $id);
    }

    public function type($type)
    {
        return $this->where('type', (int) $type);
    }

    public function actorType($type)
    {
        return $this->where('actor_type', $type);
    }

    public function actorId($id)
    {
        return $this->where('actor_id', (int) $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('amount', $range);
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
