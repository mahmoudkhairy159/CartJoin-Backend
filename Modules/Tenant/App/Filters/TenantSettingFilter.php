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

    public function timezone($timezone)
    {
        return $this->where('timezone', $timezone);
    }

    public function shippingOriginCountryId($id)
    {
        return $this->where('shipping_origin_country_id', $id);
    }

    public function shippingOriginStateId($id)
    {
        return $this->where('shipping_origin_state_id', $id);
    }

    public function shippingOriginCityId($id)
    {
        return $this->where('shipping_origin_city_id', $id);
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
