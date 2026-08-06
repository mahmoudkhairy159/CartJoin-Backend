<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Models\TenantWebhookDeliveryAttempt;

final class TenantWebhookDeliveryAttemptRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantWebhookDeliveryAttempt::class;
    }

    public function queryForTenant(int $tenantId, int $deliveryId): Builder
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('tenant_webhook_delivery_id', $deliveryId)
            ->orderBy('attempt_number');
    }
}
