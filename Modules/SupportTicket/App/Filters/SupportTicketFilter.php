<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Filters;

use EloquentFilter\ModelFilter;

class SupportTicketFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('subject', "%$search%")
                ->orWhereLike('description', "%$search%");
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function priority($priority)
    {
        return $this->where('priority', $priority);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
