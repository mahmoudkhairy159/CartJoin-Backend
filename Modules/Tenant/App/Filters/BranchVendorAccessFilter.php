<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;

class BranchVendorAccessFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('branch', function ($q) use ($search) {
                $q->whereTranslationLike('name', "%$search%")
                    ->orWhereTranslationLike('slug', "%$search%")
                    ->orWhereLike('phone', "%$search%")
                    ->orWhereLike('email', "%$search%");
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

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function canStock($value)
    {
        return $this->where('can_stock', (bool) $value);
    }

    public function canFulfill($value)
    {
        return $this->where('can_fulfill', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
