<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Models\TenantWebhookDelivery;

final class TenantWebhookDeliveryRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantWebhookDelivery::class;
    }

    public function queryForTenant(int $tenantId, int $webhookId, array $filters = []): Builder
    {
        unset($filters['tenant_id'], $filters['tenant_webhook_id']);

        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('tenant_webhook_id', $webhookId)
            ->filter($filters)
            ->latest();
    }

    public function findForTenant(int $tenantId, int $webhookId, int|string $id): ?TenantWebhookDelivery
    {
        return $this->model->newQuery()
            ->with('attempts')
            ->where('tenant_id', $tenantId)
            ->where('tenant_webhook_id', $webhookId)
            ->where(function (Builder $query) use ($id): void {
                if (is_int($id) || ctype_digit($id)) {
                    $query->whereKey((int) $id);

                    return;
                }

                $query->where('public_id', $id);
            })->first();
    }

    public function queryForAdmin(array $filters = []): Builder
    {
        return $this->model->newQuery()->with(['webhook', 'webhook.tenant'])->filter($filters)->latest();
    }

    public function findForAdmin(int $webhookId, int|string $id): ?TenantWebhookDelivery
    {
        return $this->model->newQuery()
            ->with(['webhook', 'webhook.tenant', 'attempts'])
            ->where('tenant_webhook_id', $webhookId)
            ->where(function (Builder $query) use ($id): void {
                if (is_int($id) || ctype_digit($id)) {
                    $query->whereKey((int) $id);

                    return;
                }

                $query->where('public_id', $id);
            })->first();
    }
}
