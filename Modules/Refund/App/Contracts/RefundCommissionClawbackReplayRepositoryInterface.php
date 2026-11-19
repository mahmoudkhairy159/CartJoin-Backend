<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Modules\Refund\App\Models\Refund;

interface RefundCommissionClawbackReplayRepositoryInterface
{
    /** @return list<Refund> */
    public function page(int $tenantId, array $originalItemIds, int $afterId, ?array $refundIds = null): array;
}
