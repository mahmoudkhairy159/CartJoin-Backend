<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Concerns;

use Illuminate\Support\Collection;
use Modules\Invoice\App\Contracts\InvoiceLookupInterface;
use Modules\Order\App\Models\Order;

/**
 * Attaches a lazily-resolved Invoice summary onto an Order model as a
 * transient `invoice_summary` property, read by OrderResource. Order does
 * NOT depend on Invoice's models or services — only this one narrow,
 * read-only contract — and degrades to `null` (never an error) if the
 * Invoice module is ever absent/unbound.
 */
trait ResolvesInvoiceSummary
{
    protected function attachInvoiceSummary(Order $order): Order
    {
        if (! app()->bound(InvoiceLookupInterface::class)) {
            return $order;
        }

        $order->invoice_summary = app(InvoiceLookupInterface::class)
            ->summaryForOrder((int) $order->id, (int) $order->tenant_id);

        return $order;
    }

    /**
     * @param  iterable<Order>  $orders
     */
    protected function attachInvoiceSummaries(iterable $orders, int $tenantId): iterable
    {
        if (! app()->bound(InvoiceLookupInterface::class)) {
            return $orders;
        }

        $collection = $orders instanceof Collection ? $orders : collect($orders);
        $orderIds = $collection->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $summaries = app(InvoiceLookupInterface::class)->summariesForOrders($orderIds, $tenantId);

        $collection->each(function (Order $order) use ($summaries): void {
            $order->invoice_summary = $summaries[(int) $order->id] ?? null;
        });

        return $orders;
    }
}
