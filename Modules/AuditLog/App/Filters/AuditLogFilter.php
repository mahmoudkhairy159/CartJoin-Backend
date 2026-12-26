<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Filters;

use Carbon\CarbonImmutable;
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
        if (count($dates) !== 2) {
            return $this;
        }

        [$from, $to] = array_values($dates);
        if (is_string($to) && strlen($to) === 10) {
            $until = CarbonImmutable::parse($to, 'UTC')->addDay()->toDateString();

            return $this->where('created_at', '>=', $from)->where('created_at', '<', $until);
        }

        return $this->whereBetween('created_at', [$from, $to]);
    }
}
