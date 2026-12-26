<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Loyalty\App\Models\LoyaltyOrderReconciliation;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

interface OrderRewardRepositoryInterface
{
    public function tenantForOrder(int $tenantId, int $orderId): Tenant;

    public function lockOrder(int $tenantId, int $orderId): Order;

    public function work(int $tenantId, int $orderId): ?LoyaltyOrderReconciliation;

    public function createWork(array $attributes): LoyaltyOrderReconciliation;

    public function refunds(Order $order): Collection;

    public function facts(Order $order, Collection $refunds, bool $testSeen): array;

    public function attention(int $tenantId): Collection;

    public function candidates(int $tenantId, int $after): Collection;

    public function updateWork(LoyaltyOrderReconciliation $record, array $changes): void;
}
