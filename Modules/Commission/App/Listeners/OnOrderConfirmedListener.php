<?php

declare(strict_types=1);

namespace Modules\Commission\App\Listeners;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Models\Order;
use Throwable;

/**
 * Subscribes to OrderConfirmed and fans out to capture a commission for each
 * vendor-owned order item.
 *
 * $afterCommit = true is mandatory: OrderConfirmed is dispatched inside
 * confirmOrder()'s DB::transaction(), so a synchronous listener could write
 * commission rows against an order that subsequently rolls back.
 */
class OnOrderConfirmedListener implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(
        private readonly CreateOrderItemCommissionAction $captureAction,
    ) {
        // $afterCommit is NOT redeclared as a property here on purpose:
        // Illuminate\Bus\Queueable (used above) already declares it, and PHP
        // treats a class property that differs from the trait's — by type or
        // by default value — as a fatal class-composition error, which takes
        // down every request that merely autoloads this listener. Setting it
        // through the trait's own state keeps the "always run after commit"
        // guarantee described in the class docblock.
        $this->afterCommit = true;
    }

    public function handle(OrderConfirmed $event): void
    {
        $order = $event->order;

        // Re-resolve the tenant context from the order row — never trust
        // any in-memory claim the dispatcher carried.
        if (! $order instanceof Order) {
            Log::warning('OrderConfirmed listener: order not found / wrong type.', [
                'order_id' => $order->id ?? null,
            ]);

            return;
        }

        // Reload the order fresh from the DB (the queued listener serializes
        // only the id via SerializesModels).
        $order = Order::with('items.product')->find($order->id);

        if ($order === null) {
            Log::warning('OrderConfirmed listener: order missing on replay.', ['order_id' => $event->order->id]);

            return;
        }

        $captured = 0;
        foreach ($order->items as $item) {
            try {
                $commission = $this->captureAction->execute($item);
                if ($commission !== null) {
                    $captured++;
                }
            } catch (Throwable $e) {
                // A single item's failure must not abort its siblings; the
                // action's own transaction rolled back the partial row.
                Log::error('Commission capture failed for order item.', [
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'reason' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Commission capture complete for order.', [
            'order_id' => $order->id,
            'items_captured' => $captured,
        ]);
    }
}
