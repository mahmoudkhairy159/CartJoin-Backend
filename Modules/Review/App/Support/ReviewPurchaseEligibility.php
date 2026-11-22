<?php

declare(strict_types=1);

namespace Modules\Review\App\Support;

use Illuminate\Database\Query\Builder;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;

final class ReviewPurchaseEligibility
{
    public static function apply(Builder $orders): Builder
    {
        return $orders->where('orders.status', OrderStatusCode::DELIVERED->value)
            ->whereNull('orders.replacement_for_return_id')
            ->where('orders.payment_status', '!=', PaymentStatusCode::REFUNDED->value)
            ->whereNotExists(fn (Builder $receipt) => $receipt->selectRaw('1')->from('order_fulfillment_receipts')
                ->whereColumn('order_fulfillment_receipts.order_id', 'orders.id')
                ->whereColumn('order_fulfillment_receipts.tenant_id', 'orders.tenant_id')
                ->where('order_fulfillment_receipts.target_status', OrderStatusCode::DELIVERED->value)
                ->where('order_fulfillment_receipts.is_test', 1))
            ->whereNotExists(fn (Builder $history) => $history->selectRaw('1')->from('order_status_history')
                ->whereColumn('order_status_history.order_id', 'orders.id')
                ->whereColumn('order_status_history.tenant_id', 'orders.tenant_id')
                ->where('order_status_history.to_status', OrderStatus::DELIVERED->value)
                ->where('order_status_history.is_test', 1));
    }
}
