<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Filters;

use EloquentFilter\ModelFilter;

class AuditLogFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('actor_name', "%$search%")
                ->orWhereLike('ip_address', "%$search%")
                ->orWhereLike('user_agent', "%$search%")
                ->orWhereLike('url', "%$search%")
                ->orWhereLike('auditable_type', "%$search%");
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function event($event)
    {
        return $this->where('event', $event);
    }

    public function auditableType($type)
    {
        return $this->where('auditable_type', $type);
    }

    public function auditableId($id)
    {
        return $this->where('auditable_id', $id);
    }

    public function actorType($type)
    {
        return $this->where('actor_type', $type);
    }

    public function actorId($id)
    {
        return $this->where('actor_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
