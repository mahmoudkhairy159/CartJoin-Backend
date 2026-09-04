<?php

declare(strict_types=1);

namespace Modules\Order\App\Filters;

use EloquentFilter\ModelFilter;

class OrderStatusHistoryFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('comment', "%$search%")
                ->orWhereHas('order', function ($q) use ($search) {
                    $q->whereLike('order_number', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function orderId($id)
    {
        return $this->where('order_id', $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function toStatus($status)
    {
        return $this->where('to_status', $status);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
