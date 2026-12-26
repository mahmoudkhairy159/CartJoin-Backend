<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\AuditLog\App\Contracts\AuditLogRepositoryInterface;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\AuditLog\App\Support\AuditProperties;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

final class AuditLogRepository extends CustomBaseRepository implements AuditLogRepositoryInterface
{
    public function recordTransactional(?int $tenantId, string $event, Model $subject, array $properties = [], ?Model $actor = null): void
    {
        AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'original_tenant_id' => $tenantId,
            'event_id' => (string) Str::uuid(),
            'occurred_at' => now(),
            'log_name' => 'audit',
            'description' => $event,
            'event' => $event,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'causer_type' => $actor?->getMorphClass(),
            'causer_id' => $actor?->getKey(),
            'properties' => AuditProperties::sanitize($properties),
        ]);
    }

    public function model(): string
    {
        return AuditLog::class;
    }

    public function getAllForAdmin(array $filters = []): Builder
    {
        return $this->model->newQuery()
            ->filter($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function findForAdmin(int|string $id): ?AuditLog
    {
        return $this->model->newQuery()
            ->whereKey($id)
            ->first();
    }

    public function getAllForTenant(int $tenantId, array $filters = []): Builder
    {
        unset($filters['tenant_id'], $filters['tenantId']);

        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->filter($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function findForTenant(int $tenantId, int|string $id): ?AuditLog
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->whereKey($id)
            ->first();
    }
}
