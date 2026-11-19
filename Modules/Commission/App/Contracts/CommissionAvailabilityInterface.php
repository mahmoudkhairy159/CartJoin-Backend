<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

interface CommissionAvailabilityInterface
{
    public function refreshOrder(int $tenantId, int $orderId): int;

    public function repair(): int;
}
