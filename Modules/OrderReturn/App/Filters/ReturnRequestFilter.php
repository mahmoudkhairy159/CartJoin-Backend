<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ReturnRequestFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('return_number', "%$search%")
                ->orWhereLike('reason', "%$search%")
                ->orWhereLike('notes', "%$search%")
                ->orWhereHas('order', function ($q) use ($search) {
                    $q->whereLike('order_number', "%$search%");
                })
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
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

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function refundMethod($method)
    {
        return $this->where('refund_method', $method);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
