<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

interface CommissionAvailabilityInterface
{
    public function refreshOrder(int $tenantId, int $orderId): int;

    public function repair(): int;

    public function approveSubsidy(int $tenantId, int $vendorId, int $currencyId, int $commissionId): bool;
}
