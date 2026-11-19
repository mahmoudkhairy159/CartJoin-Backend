<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Carbon\CarbonImmutable;

interface HistoricalDispatchRepositoryInterface
{
    public function forOrder(int $tenantId, int $orderId, CarbonImmutable $knowledgeAsOf): array;
}
