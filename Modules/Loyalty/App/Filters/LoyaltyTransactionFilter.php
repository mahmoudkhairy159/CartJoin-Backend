<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Filters;

use EloquentFilter\ModelFilter;

class LoyaltyTransactionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('notes', "%$search%");
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function loyaltyAccountId($id)
    {
        return $this->where('loyalty_account_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
