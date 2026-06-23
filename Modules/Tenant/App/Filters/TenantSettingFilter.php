<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;

class TenantSettingFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
    }

    public function taxMode($mode)
    {
        return $this->where('tax_mode', $mode);
    }

    public function marketplaceMode($mode)
    {
        return $this->where('marketplace_mode', $mode);
    }

    public function allowGuestCheckout($value)
    {
        return $this->where('allow_guest_checkout', (bool) $value);
    }

    public function vendorMarketplaceEnabled($value)
    {
        return $this->where('vendor_marketplace_enabled', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
