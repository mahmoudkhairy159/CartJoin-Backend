<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Loyalty\App\Contracts\LoyaltyEarningInterface;
use Modules\Loyalty\App\DTOs\DeliveredOrderData;
use Modules\Loyalty\App\DTOs\DeliveredOrderItemData;
use Modules\Order\App\Events\OrderDelivered;

/**
 * Consume OrderDelivered after commit, deriving eligible delivered order items
 * and awarding points idempotently per item under the order's tenant.
 */
final class AwardDeliveredOrderLoyalty implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public function __construct(private readonly LoyaltyEarningInterface $earning) {}

    public function handle(OrderDelivered $event): void
    {
        $order = $event->order;
        $items = $order->items->map(fn ($item) => new DeliveredOrderItemData(
            orderItemId: (int) $item->id,
            productId: $item->product_id !== null ? (int) $item->product_id : null,
            categoryId: null, // derived via product if needed
            brandId: null,
            vendorId: null,
            quantity: (int) $item->quantity,
            unitPrice: (string) $item->unit_price,
            lineTotal: (string) $item->line_total,
            taxAmount: (string) $item->tax_amount,
            discountAmount: (string) $item->unit_discount,
        ))->all();

        $this->earning->awardDeliveredItems(new DeliveredOrderData(
            tenantId: (int) $order->tenant_id,
            orderId: (int) $order->id,
            userId: (int) $order->user_id,
            currencyId: (int) $order->currency_id,
            items: $items,
            isFirstOrder: false, // determined by the service via prior-order lookup
            sourceEventKey: 'order-delivered:'.$order->id,
        ));
    }
}
