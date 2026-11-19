<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonInterface;

interface PhysicalTestProvenanceReadInterface
{
    /** Canonical test order IDs observed strictly before the cutoff; at most 200 requested IDs. */
    public function forOrders(int $tenantId, array $orderIds, CarbonInterface $exclusiveAsOf): array;
}
