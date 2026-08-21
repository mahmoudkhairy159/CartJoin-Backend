<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;

class BranchAddressFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            // `address` and `label` moved to branch_address_translations.
            $q->whereTranslationLike('address', "%$search%")
                ->orWhereTranslationLike('label', "%$search%")
                ->orWhereLike('postal_code', "%$search%")
                ->orWhereHas('branch', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereTranslationLike('slug', "%$search%");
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

    public function branchId($id)
    {
        return $this->where('branch_id', $id);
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
