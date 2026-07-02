<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Filters;

use EloquentFilter\ModelFilter;

class SupportTicketAttachmentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('file_name', "%$search%");
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function ticketId($id)
    {
        return $this->where('ticket_id', $id);
    }

    public function supportTicketMessageId($id)
    {
        return $this->where('support_ticket_message_id', $id);
    }

    public function visibility($visibility)
    {
        return $this->where('visibility', (int) $visibility);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
