<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Loyalty\App\Contracts\LoyaltyAllocationInterface;
use Modules\Loyalty\App\Contracts\LoyaltyEarningInterface;
use Modules\Loyalty\App\DTOs\DeliveredOrderData;
use Modules\Loyalty\App\DTOs\DeliveredOrderItemData;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Support\Money;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Events\OrderDelivered;

/**
 * Consume OrderDelivered after commit, deriving eligible delivered order items
 * and awarding points idempotently per item under the order's tenant.
 */
final class AwardDeliveredOrderLoyalty implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly LoyaltyEarningInterface $earning,
        private readonly LoyaltyAllocationInterface $allocations,
    ) {}

    public function handle(OrderDelivered $event): void
    {
        $order = $event->order;
        if (($event->isTest ?? false) || $order->payment_status !== PaymentStatus::PAID) {
            return;
        }
        if ($order->is_guest_checkout || $order->user?->is_guest) {
            return;
        }
        $order->loadMissing('items.product.categories');
        $loyaltyByItem = collect($this->allocations->forOrder((int) $order->tenant_id, (int) $order->id))
            ->keyBy('order_item_id');
        $items = $order->items->map(fn ($item) => new DeliveredOrderItemData(
            orderItemId: (int) $item->id,
            productId: $item->product_id !== null ? (int) $item->product_id : null,
            categoryId: $item->product?->categories?->first()?->id !== null
                ? (int) $item->product->categories->first()->id
                : null,
            brandId: $item->product?->brand_id !== null ? (int) $item->product->brand_id : null,
            vendorId: $item->product?->vendor_id !== null ? (int) $item->product->vendor_id : null,
            quantity: (int) $item->quantity,
            unitPrice: (string) $item->unit_price,
            lineTotal: (string) $item->line_total,
            taxAmount: bcmul((string) $item->tax_amount, (string) max(1, (int) $item->quantity), 2),
            discountAmount: bcmul((string) $item->unit_discount, (string) max(1, (int) $item->quantity), 2),
            loyaltyDiscountAmount: Money::fromMinor((int) ($loyaltyByItem->get((int) $item->id)['value_minor'] ?? 0)),
        ))->all();

        try {
            $this->earning->awardDeliveredItems(new DeliveredOrderData(
                tenantId: (int) $order->tenant_id,
                orderId: (int) $order->id,
                userId: (int) $order->user_id,
                currencyId: (int) $order->currency_id,
                items: $items,
                isFirstOrder: false, // independently determined from prior loyalty earning
                sourceEventKey: 'order-delivered:'.$order->id,
            ));
        } catch (LoyaltyIneligibleException) {
            // A store with no loyalty programme — or one that is not active —
            // has nothing to award. That is the ordinary case for most stores,
            // not a failure: left uncaught it fails this job three times for
            // every delivery, and on the `sync` connection it propagates into
            // the request and the order cannot be marked delivered at all.
            //
            // Only ineligibility is swallowed. A genuine fault in awarding
            // still fails the job, which is what the retries are for.
        }
    }
}
