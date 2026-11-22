<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Support;

final class WebhookEventCatalog
{
    public const SCHEMA_VERSION = 1;

    public const REVIEW_PUBLISHED = 'review.published';

    public const REVIEW_PUBLICATION_VERSION = 2;

    public const SUBSCRIBABLE = [
        'order.placed', 'order.confirmed', 'order.status_changed', 'order.cancelled', 'order.delivered',
        'payment.succeeded', 'payment.failed', 'payment.refunded',
        'shipment.dispatched', 'shipment.delivered', 'shipment.status_changed',
        'inventory.low_stock', self::REVIEW_PUBLISHED, 'return.approved', 'return.refunded', 'user.registered',
    ];

    public const RETRY_DELAYS_SECONDS = [60, 300, 1800, 7200, 43200];

    public const MAX_AUTOMATIC_ATTEMPTS = 6;

    public const DISPATCH_LEASE_SECONDS = 300;

    /**
     * A reserved attempt whose row stayed open longer than this lease is
     * considered abandoned (worker died mid-flight); the recovery sweeper
     * closes its ledger entry and re-drives the delivery. The 5s connect +
     * 15s total HTTP ceiling makes 15 minutes a safe upper bound.
     */
    public const ATTEMPT_LEASE_SECONDS = 900;

    public const RESPONSE_BODY_LIMIT = 8192;

    public static function isSubscribable(string $event): bool
    {
        return in_array($event, self::SUBSCRIBABLE, true);
    }

    public static function schemaVersion(string $event): int
    {
        return $event === self::REVIEW_PUBLISHED ? self::REVIEW_PUBLICATION_VERSION : self::SCHEMA_VERSION;
    }
}
