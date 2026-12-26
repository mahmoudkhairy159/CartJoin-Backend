<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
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

    public function pending(int $tenantId): Builder
    {
        return TenantOwnershipTransfer::query()->where('tenant_id', $tenantId)->whereNull('accepted_at')
            ->whereNull('cancelled_at')->where('expires_at', '>', now());
    }

    public function eligible(int $tenantId, int $id): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)
            ->with('role')->findOrFail($id);
    }

    public function request(int $tenantId, int $from, int $to, string $reason): TenantOwnershipTransfer
    {
        return TenantOwnershipTransfer::create(['tenant_id' => $tenantId, 'requested_by_id' => $from,
            'target_admin_id' => $to, 'reason' => $reason, 'expires_at' => now()->addDay()]);
    }
}
