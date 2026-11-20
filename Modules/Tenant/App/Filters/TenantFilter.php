<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Vendor\App\Enums\TenantVendorStatus;

class TenantFilter extends ModelFilter
{
    public function exactId(int $id): static
    {
        return $this->where('tenants.id', $id);
    }

    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereLike('code', "%$search%")
                ->orWhereLike('email', "%$search%")
                ->orWhereLike('phone', "%$search%");
        });
    }

    public function isActive($value)
    {
        return $this->where('is_active', $value);
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function vendorId($vendorId)
    {
        return $this->whereHas('tenantVendors', function ($query) use ($vendorId): void {
            $query
                ->where('vendor_id', $vendorId)
                ->where('status', TenantVendorStatus::APPROVED->value);
        });
    }
}
