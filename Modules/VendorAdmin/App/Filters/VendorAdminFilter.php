<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class VendorAdminFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('name', "%$search%")
                ->orWhereLike('email', "%$search%")
                ->orWhereHas('vendor', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%");
                });
        });
    }

    public function isActive($isActive)
    {
        return $this->where('is_active', $isActive);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function roleId($id)
    {
        return $this->whereHas('role', fn ($role) => $role->whereKey($id)
            ->whereColumn('vendor_roles.vendor_id', 'vendor_admins.vendor_id'));
    }

    public function isOwner($value)
    {
        return $this->where('is_owner', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates)) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
