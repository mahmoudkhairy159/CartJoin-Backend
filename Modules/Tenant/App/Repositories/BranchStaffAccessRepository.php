<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Contracts\BranchStaffAccessRepositoryInterface;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class BranchStaffAccessRepository extends CustomBaseRepository implements BranchStaffAccessRepositoryInterface
{
    public function model(): string
    {
        return TenantBranch::class;
    }

    public function lockTenant(int $tenantId): void
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
    }

    public function staff(int $tenantId, int $staffId, bool $lock = false): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($staffId);
    }

    public function assigned(int $tenantId, int $staffId): array
    {
        return DB::table('tenant_admin_branch_access as access')->join('tenant_branches as branch', function ($join): void {
            $join->on('branch.id', '=', 'access.tenant_branch_id')->on('branch.tenant_id', '=', 'access.tenant_id');
        })->where('access.tenant_id', $tenantId)->where('access.tenant_admin_id', $staffId)
            ->whereIn('branch.status', [TenantBranchStatus::ACTIVE->value, TenantBranchStatus::CLOSING->value])
            ->orderBy('branch.id')->pluck('branch.id')->map(fn ($id) => (int) $id)->all();
    }

    public function assignable(int $tenantId, array $ids): bool
    {
        return TenantBranch::query()->where('tenant_id', $tenantId)->whereIn('id', $ids)
            ->where('status', TenantBranchStatus::ACTIVE->value)->count() === count($ids);
    }

    public function replace(TenantAdmin $staff, bool $restricted, array $branchIds): void
    {
        $scope = ['tenant_id' => (int) $staff->tenant_id, 'tenant_admin_id' => (int) $staff->id];
        DB::table('tenant_admin_branch_access')->where($scope)->delete();
        if ($branchIds !== []) {
            DB::table('tenant_admin_branch_access')->insert(array_map(fn (int $id): array => $scope + ['tenant_branch_id' => $id], $branchIds));
        }
        $staff->branch_access_restricted = $restricted ? 1 : 0;
        $staff->save();
        $staff->revokeTokens();
    }
}
