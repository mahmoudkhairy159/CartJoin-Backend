<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Tenant\App\Contracts\TenantLifecycleServiceInterface;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;
use Modules\Tenant\App\Exceptions\TenantLifecycleConflict;
use Modules\Tenant\App\Models\Tenant;

final readonly class TenantLifecycleService implements TenantLifecycleServiceInterface
{
    public function __construct(private TenantRepositoryInterface $tenants, private AuditLogServiceInterface $audit) {}

    public function state(int $tenantId): array
    {
        return $this->describe($this->tenants->lifecycleTenant($tenantId));
    }

    public function change(int $tenantId, string $action, string $reason, int $expectedVersion, Admin $actor): array
    {
        return DB::transaction(function () use ($tenantId, $action, $reason, $expectedVersion, $actor): array {
            $tenant = $this->tenants->lifecycleTenant($tenantId, lock: true);
            $before = $this->describe($tenant);
            if ($before['lifecycle_version'] !== $expectedVersion) {
                throw new TenantLifecycleConflict('stale_version', $before);
            }

            $nextState = match ([$before['lifecycle_state'], $action]) {
                ['active', 'suspend'] => 'suspended',
                ['suspended', 'reactivate'] => 'active',
                ['active', 'archive'], ['suspended', 'archive'] => 'archived',
                default => throw new TenantLifecycleConflict('invalid_transition', $before),
            };

            $changedAt = now();
            $this->tenants->saveLifecycle($tenant, [
                'is_active' => (int) ($nextState === 'active'),
                'lifecycle_version' => $expectedVersion + 1,
                'lifecycle_reason' => $reason,
                'lifecycle_changed_at' => $changedAt,
                'archived_at' => $nextState === 'archived' ? $changedAt : null,
            ]);
            $this->tenants->revokeTenantStaffSessions($tenantId);
            $after = $this->describe($tenant);
            $this->audit->recordTransactional($tenantId, 'tenant.'.$action, $tenant, ['before' => $before, 'after' => $after], $actor);

            return $after;
        }, 3);
    }

    public function deletionPreview(int $tenantId): array
    {
        return $this->preview($this->tenants->lifecycleTenant($tenantId));
    }

    public function deleteEmptyTenant(int $tenantId, Admin $actor): void
    {
        try {
            DB::transaction(function () use ($tenantId, $actor): void {
                $tenant = $this->tenants->lifecycleTenant($tenantId, lock: true);
                $preview = $this->preview($tenant);
                if (! $preview['can_delete']) {
                    throw new TenantLifecycleConflict('deletion_blocked', $preview);
                }

                $this->audit->recordTransactional($tenantId, 'tenant.deleted', $tenant, $this->describe($tenant), $actor);
                $this->tenants->deleteEmptyTenant($tenant);
            }, 3);
        } catch (QueryException $exception) {
            // Restrictive foreign keys are the last line of defense for concurrently written evidence.
            if (str_starts_with((string) $exception->getCode(), '23')) {
                throw new TenantLifecycleConflict('deletion_blocked', ['can_delete' => false, 'blockers' => ['retained_dependencies']]);
            }

            throw $exception;
        }
    }

    private function preview(Tenant $tenant): array
    {
        $state = $this->describe($tenant);
        $blockers = $this->tenants->retainedData((int) $tenant->id);
        if ($state['lifecycle_state'] === 'active') {
            array_unshift($blockers, 'active_tenant');
        }

        return ['can_delete' => $blockers === [], 'blockers' => $blockers, ...$state];
    }

    private function describe(Tenant $tenant): array
    {
        return [
            'is_active' => (int) $tenant->is_active,
            'lifecycle_state' => $tenant->lifecycleState(),
            'lifecycle_version' => (int) ($tenant->lifecycle_version ?? 1),
            'reason' => $tenant->lifecycle_reason,
            'changed_at' => $tenant->lifecycle_changed_at?->toIso8601String(),
        ];
    }
}
