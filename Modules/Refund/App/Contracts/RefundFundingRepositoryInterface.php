<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Models\Refund;

interface RefundFundingRepositoryInterface
{
    public function lockOrder(Order $order): Order;

    public function orderFor(Refund $refund, bool $lock = false): ?Order;

    public function requireOrder(Refund $refund): Order;

    public function itemIds(Order $order): Collection;

    public function orderItems(Order $order, ?array $itemIds = null, bool $lock = false): Collection;

    public function reservedLines(Order $order, array $orderItemIds, ?int $excludingCommandId = null): Collection;

    public function reservedShipping(Order $order, ?RefundFundingRail $rail = null): string;

    public function walletLineTotals(Order $order): Collection;

    public function allocatedAmount(Payment $payment, int $orderId): ?string;

    public function reservedByPayment(Payment $payment, int $orderId): string;

    public function reservedByRail(Order $order, RefundFundingRail $rail): string;

    public function holdsLegacyRefund(Order $order): bool;

    public function capturedGiftCards(Order $order): string;

    public function hasSingleInvoiceOrder(Payment $payment): bool;

    public function paymentsForAllocation(Order $order, bool $lock = false): Collection;

    public function paymentFor(Refund $refund, bool $lock = false): ?Payment;

    public function lockReplacementPayment(Order $order, int $paymentId): ?Payment;

    public function gatewayFor(Payment $payment): ?PaymentGateway;

    public function paymentsForCache(Order $order): Collection;

    public function settledByPayment(Order $order, Collection $payments): Collection;

    public function settledLines(Order $order): Collection;

    public function cachePayment(Order $order, Payment $payment, array $changes): void;

    public function cacheLine(Order $order, OrderItem $item, string $amount, int $quantity): void;

    public function cacheOrder(Order $order, array $changes): void;
}
