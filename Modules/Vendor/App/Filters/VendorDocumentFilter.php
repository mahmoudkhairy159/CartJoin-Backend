<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Filters;

use EloquentFilter\ModelFilter;

class VendorDocumentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('path', "%$search%")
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

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function expiry($value): static
    {
        $today = now('UTC')->toDateString();

        return match ($value) {
            'expired' => $this->whereDate('expires_on', '<', $today),
            'expiring' => $this->whereBetween('expires_on', [$today, now('UTC')->addDays(30)->toDateString()]),
            'undated' => $this->whereNull('expires_on'),
            default => $this,
        };
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
