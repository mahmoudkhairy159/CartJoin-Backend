<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;

class TenantVendorSettlementSettingFilter extends ModelFilter
{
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

    public function cadence($cadence)
    {
        return $this->where('cadence', $cadence);
    }

    public function isEnabled($enabled)
    {
        return $this->where('is_enabled', $this->toBool($enabled));
    }

    private function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
