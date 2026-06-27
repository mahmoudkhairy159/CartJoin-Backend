<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class TenantAdminAddressFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('address', "%$search%")
                ->orWhereLike('label', "%$search%")
                ->orWhereLike('postal_code', "%$search%")
                ->orWhereHas('admin', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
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

    public function adminId($id)
    {
        return $this->where('admin_id', $id);
    }

    public function countryId($id)
    {
        return $this->where('country_id', $id);
    }

    public function stateId($id)
    {
        return $this->where('state_id', $id);
    }

    public function cityId($id)
    {
        return $this->where('city_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
