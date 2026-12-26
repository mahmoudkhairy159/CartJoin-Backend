<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Throwable;

interface OrderItemCommissionRepositoryInterface
{
    public function findByOrderItem(int $tenantId, int $orderItemId): ?OrderItemCommission;

    public function lockItemForCapture(OrderItem $item): bool;

    public function captureFailure(OrderItem $item): ?object;

    public function recordCaptureFailure(OrderItem $item, int $vendorId, ?int $categoryId, ?ResolvedRate $rate, Throwable $error): void;

    public function clearCaptureFailure(OrderItem $item): void;

    public function captureFailuresToRetry(): Collection;

    public function deferCaptureFailure(int $tenantId, int $failureId): void;

    public function unresolvedCaptureCandidates(int $tenantId, int $vendorId, int $currencyId, string $to): LazyCollection;

    public function hasRepairedCapture(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): bool;

    public function subsidyReviewPage(int $afterId, int $limit): array;

    public function hasClearedSubsidyReview(int $tenantId, int $vendorId, int $currencyId, int $sourceId): bool;

    public function lockForReversal(int $tenantId, int $commissionId): ?OrderItemCommission;

    public function findScopedOrder(int $orderId, ?int $tenantId): ?Order;

    public function itemForCapture(int $itemId, ?int $tenantId, ?int $orderId = null): ?OrderItem;

    public function loadCaptureItems(Order $order): void;

    public function confirmedAt(Order $order): ?DateTimeInterface;

    public function wasConfirmed(Order $order): bool;

    public function lockCaptured(int $tenantId, int $itemId): ?OrderItemCommission;

    public function persist(OrderItemCommission $commission): void;

    public function primaryCategoryId(int $productId): ?int;

    public function markReversedIfUnsettled(OrderItemCommission $commission): void;

    public function markSettled(int $tenantId, int $vendorId, int $currencyId, array $commissionIds): int;

    public function statementFees(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable;

    public function recognizedFees(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, bool $unsettledOnly = false): Collection;

    public function feesForItems(int $tenantId, int $vendorId, int $currencyId, array $itemIds): Collection;

    public function recognizedItemIds(int $tenantId, int $vendorId, int $currencyId): QueryBuilder;
}
