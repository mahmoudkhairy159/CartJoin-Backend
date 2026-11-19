<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use DateTimeInterface;

interface FlashSaleAllocationInterface
{
    public function enabledForTenant(int $tenantId): bool;

    /** @param int[] $enrollmentIds @return array<int, int> */
    public function reservedQuantities(int $tenantId, array $enrollmentIds): array;

    public function buyerQuantity(int $tenantId, int $enrollmentId, int $userId): int;

    public function reserve(int $tenantId, int $orderId, int $orderItemId, int $enrollmentId, int $variantId, int $userId, int $quantity, int $currencyId, string $salePrice, string $discountAmount, DateTimeInterface $evaluatedAt): void;

    public function captureForOrder(int $tenantId, int $orderId): void;

    public function releaseForOrder(int $tenantId, int $orderId): void;

    /** @param int[] $orderIds */
    public function acceptCod(int $tenantId, array $orderIds): void;

    /** @param int[] $orderIds */
    public function extendForBankProof(int $tenantId, array $orderIds, DateTimeInterface $expiresAt): void;

    /** @param int[] $orderIds */
    public function hasExpiredHold(int $tenantId, array $orderIds, DateTimeInterface $evaluatedAt): bool;

    /** @param int[] $orderIds */
    public function hasHeldAllocations(int $tenantId, array $orderIds): bool;

    /** @return int[] */
    public function dueOrderIds(int $tenantId, int $after, DateTimeInterface $evaluatedAt): array;
}
