<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Models\TenantWebhookReplayRequest;

final class TenantWebhookReplayRequestRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantWebhookReplayRequest::class;
    }

    public function forDelivery(int $tenantId, int $deliveryId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('tenant_webhook_delivery_id', $deliveryId);
    }

    public function due(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('status', TenantWebhookDeliveryStatus::PENDING->value)
            ->where('next_dispatch_at', '<=', now());
    }
}
