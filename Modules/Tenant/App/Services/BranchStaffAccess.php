<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Contracts\BranchStaffAccessRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class BranchStaffAccess implements BranchStaffAccessInterface
{
    public function __construct(private BranchStaffAccessRepositoryInterface $repository, private AuditLogServiceInterface $audit) {}

    public function access(int $tenantId, int $staffId, TenantAdmin $actor): array
    {
        $this->authorizeOwner($actor, $tenantId, $staffId);
        $staff = $this->repository->staff($tenantId, $staffId);

        return ['restricted' => (bool) $staff->branch_access_restricted, 'branch_ids' => $this->repository->assigned($tenantId, $staffId)];
    }

    public function replace(int $tenantId, int $staffId, bool $restricted, array $branchIds, TenantAdmin $actor): array
    {
        return DB::transaction(function () use ($tenantId, $staffId, $restricted, $branchIds, $actor): array {
            $this->repository->lockTenant($tenantId);
            $currentActor = $this->repository->staff($tenantId, (int) $actor->id, lock: true);
            $this->authorizeOwner($currentActor, $tenantId, $staffId);
            $staff = $this->repository->staff($tenantId, $staffId, lock: true);
            abort_if($staff->is_owner, 409);
            $ids = $restricted ? $this->validateAssignment($tenantId, $currentActor, $branchIds) : [];
            $this->repository->replace($staff, $restricted, $ids);
            $this->audit->recordTransactional($tenantId, 'tenant_staff.branch_access_changed', $staff, ['restricted' => $restricted, 'branch_ids' => $ids], $currentActor);

            return ['restricted' => $restricted, 'branch_ids' => $ids];
        }, 3);
    }

    public function currentBranchIds(int $tenantId): ?array
    {
        if (! str_starts_with((string) request()->route()?->getName(), 'tenant-api.')) {
            return null;
        }
        $actor = Auth::guard('tenant-api')->user();
        if (! $actor instanceof TenantAdmin) {
            return null;
        }

        if ((int) $actor->tenant_id !== $tenantId) {
            return [];
        }

        return $this->branchIdsForActor($this->repository->staff($tenantId, (int) $actor->id));
    }

    public function validateAssignment(int $tenantId, TenantAdmin $actor, array $branchIds): array
    {
        $this->authorizeOwner($actor, $tenantId, 0);
        abort_unless($actor->hasPermission('tenant-admins.assign-branches'), 403);
        $ids = array_values(array_unique(array_map('intval', $branchIds)));
        sort($ids);
        abort_unless($ids !== [] && $this->repository->assignable($tenantId, $ids), 404);

        return $ids;
    }

    public function branchIdsForActor(TenantAdmin $actor): ?array
    {
        return $actor->branch_access_restricted ? $this->repository->assigned((int) $actor->tenant_id, (int) $actor->id) : null;
    }

    private function authorizeOwner(TenantAdmin $actor, int $tenantId, int $staffId): void
    {
        abort_unless((int) $actor->tenant_id === $tenantId && $actor->is_owner && $actor->is_active
            && ! $actor->blocked && $actor->deleted_by_user_at === null && (int) $actor->id !== $staffId, 403);
    }
}
