<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;

class SupportTicketFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('subject', "%$search%")
                ->orWhereLike('description', "%$search%")
                ->orWhereLike('response', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', (int) $status);
    }

    public function priority($priority)
    {
        return $this->where('priority', (int) $priority);
    }

    public function topic($topic)
    {
        return $this->where('topic', (int) $topic);
    }

    public function orderId($id)
    {
        return $this->where('order_id', (int) $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function creatorType($type)
    {
        return $this->where('creator_type', $type);
    }

    public function creatorId($id)
    {
        return $this->where('creator_id', $id);
    }

    public function assignedType($type)
    {
        return $this->where('assigned_type', $type);
    }

    public function assignedId($id)
    {
        return $this->where('assigned_id', $id);
    }

    public function reviewedBy($id)
    {
        return $this->where('reviewed_by', $id);
    }

    public function unassigned($value)
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? $this->whereNull('assigned_id') : $this;
    }

    public function unrouted($value)
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? $this->whereNull('tenant_id') : $this;
    }

    public function slaOverdue($value)
    {
        if (! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            return $this;
        }

        return $this->whereIn('status', SupportTicketStatus::openValues())
            ->where(function ($query): void {
                $query->where('resolution_due_at', '<=', now())->orWhere(function ($query): void {
                    $query->whereNull('first_responded_at')->where('first_response_due_at', '<=', now());
                });
            });
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
