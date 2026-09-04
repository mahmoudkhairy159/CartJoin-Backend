<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

/**
 * Release an uncaptured Wallet hold when payment fails before confirmation
 * (T079). Idempotent and after-commit; a captured order is untouched.
 *
 * 079-multi-vendor-checkout: an invoice-level payment carries no
 * `order_id`, so the release iterates `Payment::affectedOrders()` — every
 * child order of the umbrella invoice (only the first ever holds a wallet
 * tender, but releaseOrder() is idempotent for the rest).
 */
final class ReleaseWalletOnPaymentFailed implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly WalletCheckoutInterface $checkout,
    ) {}

    public function handle(PaymentFailed $event): void
    {
        $payment = $event->payment;
        $tenantId = $payment->tenant_id ?? null;

        if ($tenantId === null) {
            return;
        }

        foreach ($payment->affectedOrders() as $order) {
            $orderId = (int) $order->id;

            $this->checkout->releaseOrder(new WalletOrderReleaseData(
                tenantId: (int) $tenantId,
                orderId: $orderId,
                idempotencyKey: SourceEventKeyBuilder::holdRelease((int) $tenantId, $orderId, 'payment-failed'),
                reason: 'payment-failed',
            ));
        }
    }
}
