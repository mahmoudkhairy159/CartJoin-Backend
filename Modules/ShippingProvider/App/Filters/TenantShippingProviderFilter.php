<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class TenantShippingProviderFilter extends ModelFilter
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

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function isActive($value)
    {
        return $this->where('is_active', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
