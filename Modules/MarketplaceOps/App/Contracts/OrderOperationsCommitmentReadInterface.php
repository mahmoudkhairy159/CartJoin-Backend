<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\MarketplaceOps\App\DTOs\OrderOperationsCommitmentBatch;

interface OrderOperationsCommitmentReadInterface
{
    public function dueBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): OrderOperationsCommitmentBatch;

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array;
}
