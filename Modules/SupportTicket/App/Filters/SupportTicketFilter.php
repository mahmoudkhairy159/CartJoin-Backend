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

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
