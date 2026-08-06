<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Models\TenantWebhook;

final class TenantWebhookRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantWebhook::class;
    }

    public function queryForTenant(int $tenantId, array $filters = []): Builder
    {
        unset($filters['tenant_id']);

        return $this->model->newQuery()->where('tenant_id', $tenantId)->filter($filters)->latest();
    }

    public function findForTenant(int $tenantId, int|string $id): ?TenantWebhook
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->first();
    }

    public function queryForAdmin(array $filters = []): Builder
    {
        return $this->model->newQuery()->with('tenant')->filter($filters)->latest();
    }

    public function findForAdmin(int|string $id): ?TenantWebhook
    {
        return $this->model->newQuery()->find($id);
    }

    public function activeForEvent(int $tenantId, string $eventType): Builder
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->whereNull('blocked_at')
            ->whereJsonContains('events', $eventType);
    }
}
