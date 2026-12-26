<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantOwnershipTransfer;

interface TenantOwnershipTransferRepositoryInterface
{
    public function eligible(int $tenantId, int $id): TenantAdmin;

    public function request(int $tenantId, int $from, int $to, string $reason): TenantOwnershipTransfer;

    public function lockActiveTenant(int $tenantId): void;

    public function pendingForActor(int $tenantId, int $actorId): ?TenantOwnershipTransfer;

    public function lockPending(int $tenantId): ?TenantOwnershipTransfer;

    public function lockForAcceptance(int $tenantId, int $targetId, int $transferId): TenantOwnershipTransfer;

    public function lockForCancellation(int $tenantId, int $requesterId, int $transferId): TenantOwnershipTransfer;

    public function persist(TenantOwnershipTransfer $transfer): void;
}
