<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\Order\App\Events\OrderConfirmed;

class IncrementFlashSaleSoldCount
{
    public function __construct(private readonly FlashSaleProductServiceInterface $products) {}

    public function handle(OrderConfirmed $event): void
    {
        $order = $event->order;
        DB::transaction(function () use ($order): void {
            DB::table('tenants')->where('id', $order->tenant_id)->lockForUpdate()->first();
            $lines = $order->items()->where('tenant_id', $order->tenant_id)
                ->whereNotNull('flash_sale_product_id')->whereNull('flash_sale_counted_at')
                ->when(Schema::hasTable('flash_sale_allocations'), fn ($query) => $query->whereNotExists(fn ($allocation) => $allocation
                    ->selectRaw('1')->from('flash_sale_allocations as a')->whereColumn('a.tenant_id', 'order_items.tenant_id')
                    ->whereColumn('a.order_item_id', 'order_items.id')))
                ->orderBy('id')->lockForUpdate()->get();
            foreach ($lines as $line) {
                if ($this->products->incrementSoldCount((int) $order->tenant_id, (int) $line->flash_sale_product_id, (int) $line->quantity)) {
                    $line->forceFill(['flash_sale_counted_at' => now()])->save();
                } else {
                    Log::warning('Flash sale cap or enrollment prevented counting a confirmed line.', ['order_item_id' => $line->id]);
                }
            }
        }, 3);
    }
}
