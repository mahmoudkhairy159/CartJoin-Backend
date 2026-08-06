<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Filters;

use EloquentFilter\ModelFilter;

final class AuditLogFilter extends ModelFilter
{
    public function search(string $search): static
    {
        return $this->where(function ($query) use ($search): void {
            $query->where('description', 'like', "%{$search}%")
                ->orWhere('log_name', 'like', "%{$search}%")
                ->orWhere('event', 'like', "%{$search}%")
                ->orWhere('subject_type', 'like', "%{$search}%");
        });
    }

    public function tenantId(int|string $tenantId): static
    {
        return $this->where('tenant_id', $tenantId);
    }

    public function event(string $event): static
    {
        return $this->where('event', $event);
    }

    public function subjectType(string $type): static
    {
        return $this->where('subject_type', $type);
    }

    public function subjectId(int|string $id): static
    {
        return $this->where('subject_id', $id);
    }

    public function causerType(string $type): static
    {
        return $this->where('causer_type', $type);
    }

    public function causerId(int|string $id): static
    {
        return $this->where('causer_id', $id);
    }

    public function dateRange(array $dates): static
    {
        return count($dates) === 2
            ? $this->whereBetween('created_at', $dates)
            : $this;
    }
}
