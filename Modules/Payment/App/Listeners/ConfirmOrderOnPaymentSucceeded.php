<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentSucceeded;

/**
 * Confirm every order a successful payment settles (and its inventory
 * reservations, wallet/gift-card/loyalty captures, status history and
 * OrderConfirmed event) via OrderServiceInterface::confirmOrder().
 *
 * 079-multi-vendor-checkout: a checkout-originated payment charges an
 * umbrella invoice covering N vendor orders and carries no `order_id`, so
 * the affected set is resolved through `Payment::affectedOrders()` —
 * `[order]` for a legacy single-order payment, the invoice's child orders
 * otherwise. Each order is confirmed in its own try/catch so one order's
 * failure never blocks its siblings; confirmOrder() itself is idempotent
 * (an order already past PENDING short-circuits), which keeps this safe to
 * run before or after Invoice's queued MarkInvoicePaidOnPaymentSucceeded.
 */
class ConfirmOrderOnPaymentSucceeded
{
    public function __construct(
        protected readonly Container $container,
    ) {}

    public function handle(PaymentSucceeded $event): void
    {
        $orders = $event->payment->affectedOrders();

        if ($orders->isEmpty()) {
            return;
        }

        $orderService = $this->container->make(OrderServiceInterface::class);

        /** @var Order $order */
        foreach ($orders as $order) {
            try {
                $orderService->confirmOrder($order);
            } catch (\Throwable $e) {
                Order::query()->where('tenant_id', $order->tenant_id)->whereKey($order->id)
                    ->whereNull('settlement_completed_at')
                    ->update(['settlement_review_at' => now()]);
                Log::error(
                    'PaymentSucceeded listener: failed to confirm order.',
                    [
                        'payment_id' => $event->payment->id,
                        'invoice_id' => $event->payment->invoice_id,
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]
                );
            }
        }
    }
}
