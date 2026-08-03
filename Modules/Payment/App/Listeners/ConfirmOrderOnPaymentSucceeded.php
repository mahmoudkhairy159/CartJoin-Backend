<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentSucceeded;

/**
 * Confirm the order (and its inventory reservations) when a payment succeeds.
 *
 * Delegates to OrderServiceInterface::confirmOrder(), which is idempotent —
 * if the order is already past PENDING it short-circuits. The Inventory
 * module is resolved through the OrderService; if Inventory is unbound, the
 * OrderService swallows the failure gracefully.
 */
class ConfirmOrderOnPaymentSucceeded
{
    public function __construct(
        protected readonly Container $container,
    ) {}

    public function handle(PaymentSucceeded $event): void
    {
        $order = $event->payment->order;

        if (! $order instanceof Order) {
            return;
        }

        try {
            $orderService = $this->container->make(OrderServiceInterface::class);
            $orderService->confirmOrder($order);
        } catch (\Throwable $e) {
            Log::error(
                'PaymentSucceeded listener: failed to confirm order.',
                [
                    'payment_id' => $event->payment->id,
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }
}
