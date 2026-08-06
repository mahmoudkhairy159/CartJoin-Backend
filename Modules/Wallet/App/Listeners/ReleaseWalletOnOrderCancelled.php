<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

/**
 * Release an uncaptured Wallet hold when an order is cancelled (T079).
 * Idempotent and after-commit; no effect if the order was already captured.
 */
final class ReleaseWalletOnOrderCancelled implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly WalletCheckoutInterface $checkout,
    ) {}

    public function handle(OrderCancelled $event): void
    {
        $order = $event->order;

        $this->checkout->releaseOrder(new WalletOrderReleaseData(
            tenantId: (int) $order->tenant_id,
            orderId: (int) $order->id,
            idempotencyKey: SourceEventKeyBuilder::holdRelease((int) $order->tenant_id, (int) $order->id, 'order-cancelled'),
            reason: 'order-cancelled',
        ));
    }
}
