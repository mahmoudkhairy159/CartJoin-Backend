<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\OrderQuantityReduction;

interface OrderQuantityReductionServiceInterface
{
    public function history(int $tenantId, int $orderId): array;

    public function request(int $tenantId, int $orderId, int $actorId, array $command): OrderQuantityReduction;

    public function abandon(int $tenantId, int $orderId, int $receiptId, int $actorId, array $command): OrderQuantityReduction;

    public function reconcile(int $tenantId, ?int $reductionId = null): void;
}
