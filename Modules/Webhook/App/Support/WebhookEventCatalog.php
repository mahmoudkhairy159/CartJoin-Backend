<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Support;

final class WebhookEventCatalog
{
    public const SCHEMA_VERSION = 1;

    public const SUBSCRIBABLE = [
        'order.placed', 'order.confirmed', 'order.status_changed', 'order.cancelled', 'order.delivered',
        'payment.succeeded', 'payment.failed', 'payment.refunded',
        'shipment.dispatched', 'shipment.delivered', 'shipment.status_changed',
        'inventory.low_stock', 'review.published', 'return.approved', 'return.refunded', 'user.registered',
    ];

    public const RETRY_DELAYS_SECONDS = [60, 300, 1800, 7200, 43200];

    public const MAX_AUTOMATIC_ATTEMPTS = 6;

    public const RESPONSE_BODY_LIMIT = 8192;

    public static function isSubscribable(string $event): bool
    {
        return in_array($event, self::SUBSCRIBABLE, true);
    }
}
