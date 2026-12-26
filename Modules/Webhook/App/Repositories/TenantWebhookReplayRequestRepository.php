<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Contracts\TenantWebhookReplayRequestRepositoryInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Models\TenantWebhookReplayRequest;

final class TenantWebhookReplayRequestRepository extends CustomBaseRepository implements TenantWebhookReplayRequestRepositoryInterface
{
    public function transition(?TenantWebhookReplayRequest $request, array $attributes): void
    {
        if ($request && ! $request->update($attributes)) {
            throw new \RuntimeException('Could not update the webhook replay.');
        }
    }

    public function completeForAttempt(int $tenantId, int $deliveryId, ?int $requestId, array $attributes): void
    {
        if ($requestId !== null) {
            $this->forDelivery($tenantId, $deliveryId)->whereKey($requestId)->update($attributes);
        }
    }

    public function recordReplay(array $attributes): TenantWebhookReplayRequest
    {
        $record = $this->create($attributes);
        if (! $record->exists) {
            throw new \RuntimeException('Could not persist the webhook record.');
        }

        return $record;
    }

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
