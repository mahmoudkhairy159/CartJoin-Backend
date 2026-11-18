<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Modules\MarketplaceOps\App\Jobs\ProjectOrderTarget;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderStatusChanged;

final class QueueOrderTarget implements ShouldHandleEventsAfterCommit
{
    public function handle(OrderConfirmed|OrderStatusChanged|OrderCancelled $event): void
    {
        if ($event->order->vendor_id === null) {
            return;
        }
        try {
            ProjectOrderTarget::dispatch((int) $event->order->tenant_id, (int) $event->order->id);
        } catch (\Throwable $error) {
            // Monitoring must not undo a confirmed order. Scheduled reconciliation repairs a failed enqueue.
            Log::warning('Marketplace operations projection enqueue failed.', ['order_id' => $event->order->id, 'error_class' => $error::class]);
        }
    }
}
