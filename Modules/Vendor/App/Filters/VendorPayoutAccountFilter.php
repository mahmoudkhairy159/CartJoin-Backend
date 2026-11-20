<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Filters;

use EloquentFilter\ModelFilter;

class VendorPayoutAccountFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider', "%$search%")
                ->orWhereHas('vendor', function ($vendorQuery) use ($search) {
                    $vendorQuery->whereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                });
        });
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function provider($provider)
    {
        return $this->where('provider', $provider);
    }

    public function isVerified($value)
    {
        if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            return $this->where('is_verified', 1)->whereNotNull('verification_version')->whereNotNull('verified_at');
        }

        return $this->where(fn ($query) => $query->where('is_verified', 0)
            ->orWhereNull('verification_version')
            ->orWhereNull('verified_at'));
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
