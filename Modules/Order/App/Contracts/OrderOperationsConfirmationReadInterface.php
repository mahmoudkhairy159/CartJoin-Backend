<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonImmutable;

interface OrderOperationsConfirmationReadInterface
{
    /** Current producer-owned immutable confirmation proof; no historical backfill. */
    public function forOrder(int $tenantId, int $orderId, CarbonImmutable $confirmedAt): ?array;

    public function sourceCoverage(?int $tenantId, ?int $vendorId, CarbonImmutable $knowledgeAsOf): array;
}
