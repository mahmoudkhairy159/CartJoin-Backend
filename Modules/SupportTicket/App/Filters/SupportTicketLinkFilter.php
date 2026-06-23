<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Filters;

use EloquentFilter\ModelFilter;

class SupportTicketLinkFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function ticketId($id)
    {
        return $this->where('ticket_id', $id);
    }

    public function relation($relation)
    {
        return $this->where('relation', $relation);
    }

    public function linkableType($type)
    {
        return $this->where('linkable_type', $type);
    }

    public function linkableId($id)
    {
        return $this->where('linkable_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
