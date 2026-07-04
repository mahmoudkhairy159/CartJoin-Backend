<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Listeners;

use Modules\Inventory\App\Events\StockReleased;

class NotifyStockReleased
{
    public function handle(StockReleased $event): void
    {
        // TODO: notify customer that reserved stock was released
    }
}
