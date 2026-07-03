<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Listeners;

use Modules\FlashSale\App\Events\FlashSaleStarted;

class BustFlashSaleStartedCache
{
    public function handle(FlashSaleStarted $event): void
    {
        $event->flashSale->products()->each(function ($product) {
            // TODO: bust display price cache per variant once Pricing cache contract is available
            // Cache::forget("price.display.{$product->tenant_id}.{$product->variant_id}");
        });

        // TODO: notify subscribed users via push notification (Notification module)
    }
}
