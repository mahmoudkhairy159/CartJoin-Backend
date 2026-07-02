<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Filters;

use EloquentFilter\ModelFilter;

class ContactMessageFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            return $q->where('name', 'LIKE', "%$search%")
                ->orWhere('phone', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%")
                ->orWhere('subject', 'LIKE', "%$search%");
        });
    }

    public function status($status): static
    {
        return $this->where('status', (int) $status);
    }

    public function userId($userId): static
    {
        return $this->where('user_id', $userId);
    }

    public function tenantId($tenantId): static
    {
        return $this->where('tenant_id', $tenantId);
    }

    public function assignedToId($assignedToId): static
    {
        return $this->where('assigned_to_id', $assignedToId);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
