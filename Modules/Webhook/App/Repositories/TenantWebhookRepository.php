<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Contracts\TenantWebhookRepositoryInterface;
use Modules\Webhook\App\Models\TenantWebhook;

final class TenantWebhookRepository extends CustomBaseRepository implements TenantWebhookRepositoryInterface
{
    public function registerEndpoint(array $attributes): TenantWebhook
    {
        $record = $this->create($attributes);
        if (! $record->exists) {
            throw new \RuntimeException('Could not persist the webhook record.');
        }

        return $record;
    }

    public function model(): string
    {
        return TenantWebhook::class;
    }

    public function queryForTenant(int $tenantId, array $filters = []): Builder
    {
        unset($filters['tenant_id']);

        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereNull('removed_at')->filter($filters)->latest();
    }

    public function findForTenant(int $tenantId, int|string $id): ?TenantWebhook
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereNull('removed_at')->whereKey($id)->first();
    }

    public function queryForAdmin(array $filters = []): Builder
    {
        return $this->model->newQuery()->with('tenant')->filter($filters)->latest();
    }

    public function findForAdmin(int|string $id, bool $lock = false): ?TenantWebhook
    {
        $query = $this->model->newQuery();
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->whereNull('removed_at')->find($id);
    }

    public function activeForEvent(int $tenantId, string $eventType): Builder
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->whereNull('removed_at')
            ->whereNull('blocked_at')
            ->whereJsonContains('events', $eventType);
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail(['id']);
    }

    public function updateEndpoint(TenantWebhook $record, array $changes): void
    {
        $this->updateStoredModel($record, $changes);
    }
}
