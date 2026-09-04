<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Filters;

use EloquentFilter\ModelFilter;

class SupportTicketMessageFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('body', "%$search%")
                ->orWhereHas('ticket', function ($q) use ($search) {
                    $q->whereLike('subject', "%$search%")
                        ->orWhereLike('description', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function visibility($visibility)
    {
        return $this->where('visibility', (int) $visibility);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function ticketId($id)
    {
        return $this->where('ticket_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
