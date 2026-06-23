<?php

declare(strict_types=1);

namespace Modules\Order\App\Filters;

use EloquentFilter\ModelFilter;

class OrderNoteFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('body', "%$search%");
    }

    public function orderId($id)
    {
        return $this->where('order_id', $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function isInternal($value)
    {
        return $this->where('is_internal', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
