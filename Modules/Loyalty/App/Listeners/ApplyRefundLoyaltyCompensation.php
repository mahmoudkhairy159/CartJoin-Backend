<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\DTOs\RefundItemData;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Refund\App\Events\RefundSucceeded;

/**
 * Consume RefundSucceeded after commit, restoring redemption value and reversing
 * earned points from persisted refund-item allocations. Idempotent per refund.
 */
final class ApplyRefundLoyaltyCompensation implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(private readonly LoyaltyRefundInterface $refund) {}

    public function handle(RefundSucceeded $event): void
    {
        $refund = $event->refund;
        $refund->loadMissing(['items.orderItem', 'order']);
        $items = $refund->items->map(fn ($item) => new RefundItemData(
            refundItemId: (int) $item->id,
            orderItemId: (int) $item->order_item_id,
            quantity: (int) $item->quantity,
            originalQuantity: max(1, (int) ($item->orderItem?->quantity ?? $item->quantity)),
            amount: (string) $item->amount,
            taxAmount: (string) ($item->tax_amount ?? '0.00'),
        ))->all();

        $this->refund->applySuccessfulRefund(new SuccessfulRefundData(
            tenantId: (int) $refund->tenant_id,
            orderId: (int) $refund->order_id,
            refundId: (int) $refund->id,
            currencyId: (int) $refund->order->currency_id,
            items: $items,
            refundAmount: (string) $refund->amount,
            sourceEventKey: 'refund:'.$refund->id,
        ));
    }
}
