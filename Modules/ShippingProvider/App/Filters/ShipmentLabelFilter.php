<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Filters;

use EloquentFilter\ModelFilter;

class ShipmentLabelFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('tracking_number', "%$search%");
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function shipmentId($id)
    {
        return $this->where('shipment_id', $id);
    }

    public function providerId($id)
    {
        return $this->where('provider_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
