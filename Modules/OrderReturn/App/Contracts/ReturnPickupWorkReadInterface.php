<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

interface ReturnPickupWorkReadInterface
{
    /** Read an unresolved carrier booking while retaining the return lock. */
    public function hasUnresolvedPickup(int $tenantId, int $returnId): bool;

    /** Customer-safe summary without account, provider exception or internal references. */
    public function publicSummary(int $tenantId, int $returnId): ?array;
}
