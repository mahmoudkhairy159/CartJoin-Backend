<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderAmendmentShippingReadInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderQuantityReductionStatus;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Repositories\OrderQuantityReductionRepository;

final readonly class OrderAmendmentGuard implements OrderAmendmentGuardInterface
{
    public function __construct(
        private OrderQuantityReductionRepository $reductions,
        private OrderAmendmentShippingReadInterface $shipping,
        private PhysicalHandoffReadInterface $handoff,
    ) {}

    public function assertEditable(Order $order): void
    {
        $tenantId = (int) $order->tenant_id;
        $orderId = (int) $order->id;
        if (! in_array($order->status, [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)
            || $order->settlement_review_at !== null || $order->isReplacement()
            || in_array($order->shipping_status, [ShippingStatus::SHIPPED, ShippingStatus::DELIVERED, ShippingStatus::RETURNED], true)
            || $this->handoff->hasForOrder($tenantId, $orderId)
            || $this->shipping->hasSealedPackingOrActiveBooking($order)
            || $this->hasPendingQuantityReduction($tenantId, $orderId)) {
            abort(409, __('order::amendments.not-editable'));
        }
    }

    public function hasPendingQuantityReduction(int $tenantId, int $orderId): bool
    {
        return $this->reductions->forOrder($tenantId, $orderId)
            ->whereIn('status', [OrderQuantityReductionStatus::PENDING->value, OrderQuantityReductionStatus::ATTENTION->value])->exists();
    }

    public function ordersWithPendingQuantityReduction(int $tenantId, array $orderIds): array
    {
        return $this->reductions->forOrders($tenantId, $orderIds)
            ->whereIn('status', [OrderQuantityReductionStatus::PENDING->value, OrderQuantityReductionStatus::ATTENTION->value])
            ->distinct()->pluck('order_id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function matchesPendingQuantityReduction(int $tenantId, int $orderId, int $receiptId): bool
    {
        return $this->reductions->forOrder($tenantId, $orderId)->whereKey($receiptId)
            ->where('status', OrderQuantityReductionStatus::PENDING->value)->exists();
    }
}
