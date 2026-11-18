<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

interface OrderRewardReconciliationInterface
{
    public function request(int $tenantId, int $orderId, bool $testDelivery = false): void;

    public function attention(int $tenantId): array;

    public function retry(int $tenantId, int $orderId, int $actorId, string $reason): void;

    public function reconcile(int $tenantId, int $orderId): void;
}
