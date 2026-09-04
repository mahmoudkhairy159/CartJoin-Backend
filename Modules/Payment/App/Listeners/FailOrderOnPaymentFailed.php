<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentFailed;

/**
 * Fail every order a failed/cancelled payment covers (releasing inventory,
 * gift-card and loyalty reservations) via OrderServiceInterface::failOrder().
 *
 * 079-multi-vendor-checkout: an invoice-level payment has no `order_id`;
 * the affected set comes from `Payment::affectedOrders()`. Orders are
 * failed one at a time in their own try/catch so a single order's failure
 * never blocks its siblings. failOrder() is idempotent and degrades
 * gracefully when Inventory is unbound.
 */
class FailOrderOnPaymentFailed
{
    public function __construct(
        protected readonly Container $container,
    ) {}

    public function handle(PaymentFailed $event): void
    {
        $orders = $event->payment->affectedOrders();

        if ($orders->isEmpty()) {
            return;
        }

        $orderService = $this->container->make(OrderServiceInterface::class);

        /** @var Order $order */
        foreach ($orders as $order) {
            try {
                $orderService->failOrder($order, $event->reason);
            } catch (\Throwable $e) {
                Log::error(
                    'PaymentFailed listener: failed to fail order.',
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
