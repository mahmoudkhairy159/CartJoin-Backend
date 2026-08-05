<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;

class SettlementFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereHas('tenant', function ($q) use ($search) {
            $q->whereTranslationLike('name', "%$search%")
                ->orWhereLike('code', "%$search%");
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

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
    }

    public function settlementNumber($number)
    {
        return $this->where('settlement_number', $number);
    }

    public function periodFrom($from)
    {
        return $this->where('period_start', '>=', $from);
    }

    public function periodTo($to)
    {
        return $this->where('period_end', '<=', $to);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
