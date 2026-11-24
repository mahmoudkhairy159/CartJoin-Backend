<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;

class TenantWebhookDeliveryFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('event_type', "%$search%")
                ->orWhereHas('webhook', function ($q) use ($search) {
                    $q->whereLike('url_origin', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status): static
    {
        if (is_string($status) && TenantWebhookDeliveryStatus::isValidName(strtoupper($status))) {
            /** @var TenantWebhookDeliveryStatus $case */
            $case = constant(TenantWebhookDeliveryStatus::class.'::'.strtoupper($status));
            $status = $case->value;
        }

        return TenantWebhookDeliveryStatus::isValidValue($status)
            ? $this->where('status', (int) $status)
            : $this;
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

    public function deliveryId(string $id): static
    {
        return $this->where('public_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
