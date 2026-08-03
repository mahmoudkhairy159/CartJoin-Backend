<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentFailed;

/**
 * Fail the order (and release its inventory reservations) when a payment fails.
 *
 * Delegates to OrderServiceInterface::failOrder(), which is idempotent and
 * already wires InventoryServiceInterface::releaseReservation(). If Inventory
 * is unbound, the OrderService degrades gracefully.
 */
class FailOrderOnPaymentFailed
{
    public function __construct(
        protected readonly Container $container,
    ) {}

    public function handle(PaymentFailed $event): void
    {
        $order = $event->payment->order;

        if (! $order instanceof Order) {
            return;
        }

        try {
            $orderService = $this->container->make(OrderServiceInterface::class);
            $orderService->failOrder($order, $event->reason);
        } catch (\Throwable $e) {
            Log::error(
                'PaymentFailed listener: failed to fail order.',
                [
                    'payment_id' => $event->payment->id,
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }
}
