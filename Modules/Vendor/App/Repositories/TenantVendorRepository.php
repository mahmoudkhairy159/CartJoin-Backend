<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Contracts\TenantVendorRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\TenantVendorTransition;

class TenantVendorRepository extends CustomBaseRepository implements TenantVendorRepositoryInterface
{
    public function model(): string
    {
        return TenantVendor::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * Load a tenant-vendor association with a row lock held for the
     * remainder of the enclosing transaction (DATA-001). A concurrent
     * transition on the same row blocks here until the first transaction
     * commits or rolls back, then re-reads the now-current committed state —
     * eliminating the read-validate-write race that allowed two competing
     * transitions to both succeed against the same stale snapshot.
     */
    public function lockForUpdateById(int $id): ?TenantVendor
    {
        return $this->model->where('id', $id)->lockForUpdate()->first();
    }

    /** Current approved state of the tenant-vendor pair, for scoped reads. */
    public function isApproved(int $tenantId, int $vendorId): bool
    {
        return $this->model->newQuery()->where(['tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'status' => TenantVendorStatus::APPROVED->value])->exists();
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }

    public function lockAndCountApproved(int $tenantId, int $limit): int
    {
        $this->lockTenant($tenantId);

        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->limit($limit)
            ->lockForUpdate()
            ->pluck('id')
            ->count();
    }

    /**
     * Append one immutable transition-history row (DATA-003). Never updates
     * an existing row — each committed transition gets its own record, so
     * provenance survives later transitions overwriting tenant_vendors' own
     * mutable approved_by_id/approved_at columns.
     */
    public function recordTransition(
        TenantVendor $association,
        ?TenantVendorStatus $fromStatus,
        TenantVendorStatus $toStatus,
        TenantVendorActorType $actorType,
        ?int $actorId,
        ?string $reason
    ): TenantVendorTransition {
        return TenantVendorTransition::create([
            'tenant_vendor_id' => $association->id,
            'tenant_id' => $association->tenant_id,
            'vendor_id' => $association->vendor_id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'reason' => $reason,
        ]);
    }

    /**
     * Scope the query to a single tenant (Constitution Principle I analogue).
     */
    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc'
    ): Builder {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find a tenant-vendor association scoped to a tenant.
     * Returns null for cross-tenant access (mapped to 404, never 403).
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?TenantVendor
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * List the `approved` tenant-vendor associations for a single vendor —
     * the vendor-portal tenant-workspace discovery query. Anti-enumeration:
     * pending/suspended/rejected rows are never returned to the portal.
     */
    public function listApprovedByVendorId(int $vendorId, int $perPage): LengthAwarePaginator
    {
        return $this->approvedWorkspaces($vendorId)
            ->orderBy('approved_at')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function findApprovedWorkspace(int $vendorId, int $tenantId): ?TenantVendor
    {
        return $this->approvedWorkspaces($vendorId)->where('tenant_id', $tenantId)->first();
    }

    private function approvedWorkspaces(int $vendorId): Builder
    {
        return $this->model->newQuery()
            ->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED)
            ->whereHas('vendor', fn (Builder $vendor) => $vendor->where('is_active', 1))
            ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('is_active', 1)->whereNull('archived_at'))
            ->with('tenant.translations');
    }

    public function getTenantVendorsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    public function updateAssociation(TenantVendor $record, array $changes): void
    {
        $this->updateStoredModel($record, $changes);
    }
}
