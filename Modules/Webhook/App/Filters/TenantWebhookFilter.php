<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Filters;

use EloquentFilter\ModelFilter;

class TenantWebhookFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('url', "%$search%");
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function isActive($value)
    {
        return $this->where('is_active', (int) $value);
    }

    public function event(string $event): static
    {
        return $this->whereJsonContains('events', $event);
    }

    public function blocked($value): static
    {
        return (int) $value === 1 ? $this->whereNotNull('blocked_at') : $this->whereNull('blocked_at');
    }

    public function disabled($value): static
    {
        return (int) $value === 1 ? $this->whereNotNull('disabled_at') : $this->whereNull('disabled_at');
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
