<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;

/**
 * Queued after-commit listener for successful refunds (T089 / US3).
 *
 * Maps Refund's order/item facts to the Wallet refund DTO and delegates to
 * the producer-owned WalletRefundInterface. Idempotent and retry-safe.
 */
final class ApplySuccessfulWalletRefund implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly WalletRefundInterface $walletRefund,
    ) {}

    public function handle(RefundSucceeded $event): void
    {
        $refund = $event->refund;
        if ($refund->funding_rail !== null) {
            return;
        }
        $refund->loadMissing(['items.orderItem', 'order']);

        $order = $refund->order;
        if ($order === null) {
            return;
        }

        // order_items.line_total is already the customer-paid, tax-inclusive
        // amount (see Refund\App\Services\RefundService) — do not add
        // tax_amount again when deriving the allocation denominator.
        $items = $refund->items->map(fn ($item) => [
            'refund_item_id' => (int) $item->id,
            'order_item_id' => (int) $item->order_item_id,
            'quantity' => (int) $item->quantity,
            'net_amount' => (string) $item->amount,
            'tax_amount' => (string) ($item->tax_amount ?? '0.00'),
            'original_line_amount' => (string) ($item->orderItem?->line_total ?? '0.00'),
            // Refund-owned authoritative cumulative cache (tax-inclusive,
            // synced before this after-commit listener runs). Used to
            // compute a deterministic cumulative restoration target instead
            // of truncating each partial refund's share independently
            // (BUG-004).
            'cumulative_line_refunded_amount' => (string) ($item->orderItem?->refunded_amount ?? '0.00'),
        ])->all();

        // Refund::$destination is cast to RefundDestination, so the old
        // `(int) $refund->destination` raised "Object of class
        // RefundDestination could not be converted to int" on every
        // successful wallet refund. Both shapes are accepted here.
        $destination = $refund->destination instanceof RefundDestination
            ? $refund->destination
            : RefundDestination::tryFrom((int) ($refund->destination ?? 1)) ?? RefundDestination::ORIGINAL_PAYMENT;

        $this->walletRefund->applySuccessfulRefund(new SuccessfulWalletRefundData(
            tenantId: (int) $refund->tenant_id,
            userId: (int) $order->user_id,
            orderId: (int) $order->id,
            refundId: (int) $refund->id,
            currencyId: (int) $refund->currency_id,
            destination: $destination,
            successfulTotal: (string) $refund->amount,
            items: $items,
            correlationId: 'refund:'.(int) $refund->id,
        ));
    }
}
