<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Filters;

use EloquentFilter\ModelFilter;

class StorefrontSettingsFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function maintenanceMode($value)
    {
        return $this->where('maintenance_mode', (bool) $value);
    }

    public function announcementBarEnabled($value)
    {
        return $this->where('announcement_bar_enabled', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
