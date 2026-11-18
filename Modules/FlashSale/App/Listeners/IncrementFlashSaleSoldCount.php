<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;

/**
 * Listens for the documented OrderConfirmed event to increment flash sale
 * sold_count when a confirmed order line item was priced at a flash-sale rate.
 *
 * LIMITATION: order_items stores no flash_sale_product_id snapshot, so the
 * listener cannot authoritatively know which flash sale priced a line. It
 * re-resolves eligibility by variant_id + tenant_id and compares the
 * resolved salePrice to the item's unit_price as a heuristic. This can miss
 * when a variant's regular price happens to equal the sale price, or when
 * the sale changed between placement and confirmation. The correct long-term
 * fix — snapshotting flash_sale_product_id on order_items at placement — is
 * Order's schema and Order's spec.
 *
 * Registered by string FQCN in FlashSale's EventServiceProvider against the
 * documented contract at documentation/planning/10-events-jobs-queues.md.
 * The OrderConfirmed event class does not yet exist in Modules/Order, so
 * the listener key is a plain string and the handler accepts a generic
 * object — Laravel never autoloads a string key until the event is dispatched.
 */
class IncrementFlashSaleSoldCount
{
    public function __construct(
        private readonly FlashSaleProductServiceInterface $flashSaleProductService,
        private readonly FlashSalePriceResolverInterface $priceResolver,
    ) {}

    /**
     * Handle an OrderConfirmed event (or any compatible event object).
     *
     * The handler is intentionally defensive: the OrderConfirmed event does
     * not exist yet, so we read orderId from the event generically and return
     * early if it cannot be resolved. A promotional side-effect must never
     * break order confirmation.
     */
    public function handle(object $event): void
    {
        try {
            $orderId = $event->orderId ?? $event->order_id ?? null;

            if ($orderId === null) {
                return;
            }

            // Read order and its items from Modules/Order (read-only access).
            // \Modules\Order\App\Models\Order and OrderItem may not exist yet;
            // if they don't, this listener is inert until Order ships them.
            $orderClass = '\\Modules\\Order\\App\\Models\\Order';
            $orderItemClass = '\\Modules\\Order\\App\\Models\\OrderItem';

            if (! class_exists($orderClass) || ! class_exists($orderItemClass)) {
                return;
            }

            $order = $orderClass::find($orderId);

            if ($order === null) {
                return;
            }

            $items = $orderItemClass::where('order_id', $orderId)->get();

            $evaluatedAt = $order->created_at ?? now();

            foreach ($items as $item) {
                // Re-resolve eligibility: is the flash sale still active,
                // within its window, and under its stock cap right now?
                $resolved = $this->priceResolver->resolve(
                    (int) $item->variant_id,
                    (int) $item->tenant_id,
                    $evaluatedAt,
                );

                if ($resolved === null) {
                    continue;
                }

                // Heuristic: only increment if the item's effective unit
                // price matches the resolved flash-sale price. Without a
                // flash_sale_product_id on order_items this is the best we
                // can do (see class docblock for the limitation).
                if (bccomp((string) $item->unit_price, (string) $resolved->salePrice, 2) !== 0) {
                    continue;
                }

                $incremented = $this->flashSaleProductService->incrementSoldCount(
                    (int) $item->tenant_id,
                    $resolved->flashSaleProductId,
                    (int) ($item->quantity ?? 1),
                );

                if (! $incremented) {
                    // Stock cap already reached — not an error, just info.
                    Log::info('FlashSale: sold_count increment skipped (cap reached)', [
                        'flash_sale_product_id' => $resolved->flashSaleProductId,
                        'order_id' => $orderId,
                        'variant_id' => $item->variant_id,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // A promotional side-effect must never break order confirmation.
            Log::error('FlashSale: failed to increment sold_count on order confirmation', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
