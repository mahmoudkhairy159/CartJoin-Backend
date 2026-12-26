<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Modules\Order\App\Models\OrderQuantityReduction;

interface OrderQuantityReductionRepositoryInterface
{
    public function hasOpen(int $tenantId, int $orderId, ?int $receiptId = null): bool;

    public function ordersWithOpen(int $tenantId, array $orderIds): array;

    public function matchesPending(int $tenantId, int $orderId, int $receiptId): bool;

    public function currentRevision(int $tenantId, int $orderId): int;

    public function history(int $tenantId, int $orderId): Collection;

    public function byCommand(int $tenantId, int $orderId, string $commandId): ?OrderQuantityReduction;

    public function record(int $tenantId, int $orderId, int $actorId, array $attributes): OrderQuantityReduction;

    public function lockedReceipt(int $tenantId, int $orderId, int $receiptId): OrderQuantityReduction;

    public function usedAbandonCommand(int $tenantId, int $orderId, string $commandId): bool;

    public function markAbandoned(OrderQuantityReduction $receipt, string $commandId, int $actorId, int $revision, string $reason): void;

    public function due(int $tenantId, ?int $receiptId): Collection;

    public function requeueOpen(int $tenantId, int $orderId, int $receiptId): void;

    public function deferPending(OrderQuantityReduction $receipt, DateTimeInterface $retryAt): void;

    public function flagPending(OrderQuantityReduction $receipt): void;

    public function lockedPending(OrderQuantityReduction $receipt): ?OrderQuantityReduction;

    public function markSettled(OrderQuantityReduction $receipt): void;
}
