<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;

interface OrderOperationsCommitmentRepositoryInterface
{
    public function retain(OrderServiceTarget $target, ?array $confirmation, ?object $policy, bool $hadPolicy): void;

    public function due(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array;

    public function projectedCount(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): int;

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $asOf): array;
}
