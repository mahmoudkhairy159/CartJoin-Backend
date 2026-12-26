<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantOwnershipTransferInterface;
use Modules\TenantAdmin\App\Contracts\TenantOwnershipTransferRepositoryInterface;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class TenantOwnershipTransferService implements TenantOwnershipTransferInterface
{
    public function __construct(private TenantOwnershipTransferRepositoryInterface $transfers, private TenantAdminServiceInterface $staff,
        private AuditLogServiceInterface $audit) {}

    public function pending(int $tenantId, TenantAdmin $actor): ?array
    {
        return $this->transfers->pending($tenantId)->where(fn ($query) => $query->where('requested_by_id', $actor->id)
            ->orWhere('target_admin_id', $actor->id))->latest('id')->first()?->summary();
    }

    public function request(int $tenantId, TenantAdmin $actor, int $targetId, string $reason, string $password): array
    {
        return DB::transaction(function () use ($tenantId, $actor, $targetId, $reason, $password): array {
            $this->lockTenant($tenantId);
            $requester = $this->transfers->eligible($tenantId, (int) $actor->id);
            abort_unless($requester->is_owner && $requester->hasPermission('my-tenant-management.update-owners'), 403);
            $this->confirmPassword($requester, $password);
            $target = $this->transfers->eligible($tenantId, $targetId);
            abort_unless($target->role?->permission_type === TenantRolePermissionType::ALL && $requester->id !== $target->id, 409);
            $pending = $this->transfers->pending($tenantId)->first();
            if ($pending !== null) {
                abort_unless($pending->requested_by_id === (int) $requester->id && $pending->target_admin_id === $targetId && $pending->reason === $reason, 409);

                return $pending->summary();
            }

            $transfer = $this->transfers->request($tenantId, (int) $requester->id, $targetId, $reason);
            $this->audit->recordTransactional($tenantId, 'tenant_ownership_transfer_requested', $transfer, ['target_admin_id' => $targetId], $requester);

            return $transfer->summary();
        }, 3);
    }

    public function accept(int $tenantId, TenantAdmin $actor, int $id, string $password): void
    {
        DB::transaction(function () use ($tenantId, $actor, $id, $password): void {
            $this->lockTenant($tenantId);
            $target = $this->transfers->eligible($tenantId, (int) $actor->id);
            $this->confirmPassword($target, $password);
            $transfer = $this->transfers->pending($tenantId)->where('target_admin_id', $target->id)->findOrFail($id);
            $requester = $this->transfers->eligible($tenantId, $transfer->requested_by_id);
            $this->staff->transferOwnership($tenantId, (int) $target->id, $transfer->reason, $requester);
            $transfer->update(['accepted_at' => now()]);
            $this->audit->recordTransactional($tenantId, 'tenant_ownership_transfer_accepted', $transfer, ['requested_by_id' => $requester->id], $target);
        }, 3);
    }

    public function cancel(int $tenantId, TenantAdmin $actor, int $id): void
    {
        DB::transaction(function () use ($tenantId, $actor, $id): void {
            $this->lockTenant($tenantId);
            $transfer = $this->transfers->pending($tenantId)->where('requested_by_id', $actor->id)->findOrFail($id);
            $transfer->update(['cancelled_at' => now()]);
            $this->audit->recordTransactional($tenantId, 'tenant_ownership_transfer_cancelled', $transfer, [], $actor);
        }, 3);
    }

    private function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->lockForUpdate()->firstOrFail();
    }

    private function confirmPassword(TenantAdmin $staff, string $password): void
    {
        if (! Hash::check($password, $staff->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => __('auth.password')]);
        }
    }
}
