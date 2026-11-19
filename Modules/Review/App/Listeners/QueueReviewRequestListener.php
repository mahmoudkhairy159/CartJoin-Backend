<?php

declare(strict_types=1);

namespace Modules\Review\App\Listeners;

use Modules\Order\App\Events\OrderDelivered;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;

/** Persist work while the durable Order publication can still retry a failed subscriber. */
final class QueueReviewRequestListener
{
    public function handle(OrderDelivered $event): void
    {
        if (($event->isTest ?? false) || $event->order->isReplacement()) {
            return;
        }
        app(ReviewDeliveryInterface::class)->schedule((int) $event->order->tenant_id,
            (int) $event->order->id, $event->occurredAt ?? null);
    }
}
