<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;

class PayoutFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider', "%$search%")
                ->orWhereLike('provider_reference', "%$search%");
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

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function settlementId($id)
    {
        return $this->where('settlement_id', $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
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
