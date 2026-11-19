<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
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
 * (the settlement completion marker is checked under lock), which keeps this safe to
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
            if ($order->status === OrderStatus::CANCELLED
                && (isset($event->payment->metadata['initial_cod_amount']) || $order->cancellation_refund_requested_at !== null)) {
                continue;
            }
            try {
                $orderService->confirmOrder($order);
            } catch (\Throwable $e) {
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
