<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Listeners;

use Modules\Inventory\App\Events\LowStockThresholdReached;

class NotifyLowStockThresholdReached
{
    public function handle(LowStockThresholdReached $event): void
    {
        // TODO: dispatch push notification to tenant
    }
}
