<?php

declare(strict_types=1);

namespace Modules\Order\App\Filters;

use Modules\Order\App\Enums\OrderAddressTypeCode;
use EloquentFilter\ModelFilter;

class OrderAddressFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('first_name', "%$search%")
                ->orWhereLike('last_name', "%$search%")
                ->orWhereLike('phone', "%$search%")
                ->orWhereLike('city', "%$search%")
                ->orWhereLike('address_line_1', "%$search%")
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

    public function type($type)
    {
        return $this->where('type', OrderAddressTypeCode::tryFromWire($type)?->value ?? 0);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
