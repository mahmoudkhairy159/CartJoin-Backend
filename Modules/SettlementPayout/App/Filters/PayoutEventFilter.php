<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;

class PayoutEventFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('event_type', "%$search%")
                ->orWhereLike('idempotency_key', "%$search%");
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function payoutId($id)
    {
        return $this->where('payout_id', $id);
    }

    public function eventType($type)
    {
        return $this->where('event_type', $type);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
