<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Filters;

use EloquentFilter\ModelFilter;

class TenantWebhookDeliveryFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('event_type', "%$search%");
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function tenantWebhookId($id)
    {
        return $this->where('tenant_webhook_id', $id);
    }

    public function eventType($type)
    {
        return $this->where('event_type', $type);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
