<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Listeners;

use Modules\FlashSale\App\Events\FlashSaleEnded;

class BustFlashSaleEndedCache
{
    public function handle(FlashSaleEnded $event): void
    {
        $event->flashSale->products()->each(function ($product) {
            // TODO: bust display price cache per variant once Pricing cache contract is available
            // Cache::forget("price.display.{$product->tenant_id}.{$product->variant_id}");
        });

        // TODO: update sold_count reporting / notify subscribed users via push notification (Notification module)
    }
}
