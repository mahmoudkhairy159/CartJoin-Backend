<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class VendorAdminInviteFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('email', "%$search%")
                ->orWhereHas('vendor', function ($q) use ($search) {
                    $q->whereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%")
                        ->orWhereLike('slug', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('role', function ($q) use ($search) {
                    $q->whereColumn('vendor_roles.vendor_id', 'vendor_admin_invites.vendor_id')->whereTranslationLike('name', "%$search%");
                });
        });
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function roleId($id)
    {
        return $this->whereHas('role', fn ($role) => $role->whereKey($id)
            ->whereColumn('vendor_roles.vendor_id', 'vendor_admin_invites.vendor_id'));
    }

    public function status(string $status): static
    {
        // Keep the same precedence as VendorAdminInviteResource, including
        // accepted or revoked invitations whose original expiry has passed.
        if ($status === 'accepted') {
            return $this->whereNotNull('accepted_at');
        }

        $this->whereNull('accepted_at');
        if ($status === 'revoked') {
            return $this->whereNotNull('revoked_at');
        }

        $this->whereNull('revoked_at');
        // SQL timestamps have second precision, while isPast() compares micros.
        $cutoff = now()->ceilSecond();

        if ($status === 'expired') {
            return $this->where('expires_at', '<', $cutoff);
        }

        return $this->where(fn ($query) => $query
            ->whereNull('expires_at')
            ->orWhere('expires_at', '>=', $cutoff));
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
