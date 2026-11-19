<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Order\App\DTOs\OrderOperationsBatch;

interface OrderOperationsReadInterface
{
    public function placedBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): OrderOperationsBatch;

    public function cancellationBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): OrderOperationsBatch;

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array;
}
