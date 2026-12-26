<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Contracts\TenantOwnershipTransferRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantOwnershipTransfer;

final class TenantOwnershipTransferRepository extends CustomBaseRepository implements TenantOwnershipTransferRepositoryInterface
{
    public function model(): string
    {
        return TenantOwnershipTransfer::class;
    }

    private function pending(int $tenantId): Builder
    {
        return TenantOwnershipTransfer::query()->where('tenant_id', $tenantId)->whereNull('accepted_at')
            ->whereNull('cancelled_at')->where('expires_at', '>', now());
    }

    public function eligible(int $tenantId, int $id): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)
            ->with(['role' => fn ($role) => $role->where('tenant_id', $tenantId)->lockForUpdate()])
            ->lockForUpdate()->findOrFail($id);
    }

    public function request(int $tenantId, int $from, int $to, string $reason): TenantOwnershipTransfer
    {
        $transfer = new TenantOwnershipTransfer(['tenant_id' => $tenantId, 'requested_by_id' => $from,
            'target_admin_id' => $to, 'reason' => $reason, 'expires_at' => now()->addDay()]);
        $this->persist($transfer);

        return $transfer;
    }

    public function lockActiveTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->lockForUpdate()->firstOrFail(['id']);
    }

    public function pendingForActor(int $tenantId, int $actorId): ?TenantOwnershipTransfer
    {
        return $this->pending($tenantId)->where(fn ($query) => $query->where('requested_by_id', $actorId)
            ->orWhere('target_admin_id', $actorId))->latest('id')->first();
    }

    public function lockPending(int $tenantId): ?TenantOwnershipTransfer
    {
        return $this->pending($tenantId)->lockForUpdate()->first();
    }

    public function lockForAcceptance(int $tenantId, int $targetId, int $transferId): TenantOwnershipTransfer
    {
        return $this->pending($tenantId)->where('target_admin_id', $targetId)->lockForUpdate()->findOrFail($transferId);
    }

    public function lockForCancellation(int $tenantId, int $requesterId, int $transferId): TenantOwnershipTransfer
    {
        return $this->pending($tenantId)->where('requested_by_id', $requesterId)->lockForUpdate()->findOrFail($transferId);
    }

    public function persist(TenantOwnershipTransfer $transfer): void
    {
        if (! $transfer->save()) {
            throw new \RuntimeException('Tenant ownership transfer was not saved.');
        }
    }
}
