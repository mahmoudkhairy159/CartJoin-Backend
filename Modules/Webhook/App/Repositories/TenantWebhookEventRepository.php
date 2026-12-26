<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Contracts\TenantWebhookEventRepositoryInterface;
use Modules\Webhook\App\Models\TenantWebhookEvent;

final class TenantWebhookEventRepository extends CustomBaseRepository implements TenantWebhookEventRepositoryInterface
{
    public function model(): string
    {
        return TenantWebhookEvent::class;
    }

    public function forTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }

    public function markPublished(TenantWebhookEvent $record, array $changes): void
    {
        $this->updateStoredModel($record, $changes);
    }

    public function reserveEvent(int $tenantId, string $key, \Closure $snapshot): TenantWebhookEvent
    {
        $event = $this->forTenant($tenantId)->firstOrCreate(
            ['tenant_id' => $tenantId, 'event_key' => $key],
            $snapshot,
        );
        if (! $event->exists) {
            throw new \RuntimeException('Unable to record the webhook event.');
        }

        return $event;
    }
}
