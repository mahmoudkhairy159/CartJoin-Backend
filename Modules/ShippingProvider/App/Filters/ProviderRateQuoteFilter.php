<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ProviderRateQuoteFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('provider', function ($q) use ($search) {
                $q->whereLike('code', "%$search%")
                    ->orWhereLike('name', "%$search%");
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

    public function providerId($id)
    {
        return $this->where('provider_id', $id);
    }

    public function shipmentId($id)
    {
        return $this->where('shipment_id', $id);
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
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
