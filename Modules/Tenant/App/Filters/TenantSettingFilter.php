<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Tenant\App\Enums\MarketplaceMode;
use Modules\Tenant\App\Enums\TaxMode;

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

    /**
     * DATA-001: the column is a tinyInteger now, but callers still filter by
     * the legacy string ('inclusive'/'exclusive'/'none') — query-builder
     * `where()` does not apply model casts, so the value is translated here.
     */
    public function taxMode($mode)
    {
        return $this->where('tax_mode', TaxMode::fromLegacy((string) $mode)->value);
    }

    public function marketplaceMode($mode)
    {
        return $this->where('marketplace_mode', MarketplaceMode::fromLegacy((string) $mode)->value);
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
