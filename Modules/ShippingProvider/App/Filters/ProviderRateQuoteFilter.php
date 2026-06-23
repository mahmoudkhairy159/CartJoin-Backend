<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Filters;

use EloquentFilter\ModelFilter;

class ProviderRateQuoteFilter extends ModelFilter
{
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
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
