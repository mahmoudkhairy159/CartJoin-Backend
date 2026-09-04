<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;

class SettlementLineFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('description', "%$search%")
                ->orWhereHas('settlement', function ($q) use ($search) {
                    $q->whereLike('settlement_number', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function settlementId($id)
    {
        return $this->where('settlement_id', $id);
    }

    public function sourceType($type)
    {
        return $this->where('source_type', $type);
    }

    public function sourceId($id)
    {
        return $this->where('source_id', $id);
    }

    public function lineType($type)
    {
        return $this->where('line_type', $type);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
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
