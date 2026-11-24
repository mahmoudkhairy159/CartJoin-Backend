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

    public const TENANT_CONCURRENCY = 4;

    public const DISPATCH_LEASE_SECONDS = 300;

    /**
     * A reserved attempt whose row stayed open longer than this lease is
     * considered abandoned (worker died mid-flight); the recovery sweeper
     * closes its ledger entry and re-drives the delivery. The 5s connect +
     * 15s total HTTP ceiling makes 15 minutes a safe upper bound.
     */
    public const ATTEMPT_LEASE_SECONDS = 900;

    public static function metadata(): array
    {
        return [
            'events' => array_map(fn (string $event): array => [
                'name' => $event,
                'schema_version' => self::schemaVersion($event),
                'example_data' => self::example($event),
            ], self::SUBSCRIBABLE),
            'delivery' => [
                'max_automatic_attempts' => self::MAX_AUTOMATIC_ATTEMPTS,
                'retry_delays_seconds' => self::RETRY_DELAYS_SECONDS,
                'connect_timeout_seconds' => (int) config('webhook.connect_timeout_seconds', 5),
                'timeout_seconds' => (int) config('webhook.timeout_seconds', 15),
                'replay_retention_days' => (int) config('webhook.replay_retention_days', 30),
                'ordered' => false,
            ],
            'signing' => [
                'versions' => [1, 2],
                'max_overlap_hours' => WebhookSignatures::MAX_OVERLAP_HOURS,
            ],
        ];
    }

    public static function testData(?string $event): array
    {
        if ($event === null || ! self::isSubscribable($event)) {
            return ['message' => 'Webhook test delivery.'];
        }

        return [
            'synthetic' => true,
            'sample_event' => $event,
            'sample_schema_version' => self::schemaVersion($event),
            'sample_data' => self::example($event),
        ];
    }

    private static function example(string $event): array
    {
        return match ($event) {
            'order.status_changed' => ['order_id' => 42, 'from_status' => 'pending', 'to_status' => 'confirmed'],
            'order.placed', 'order.confirmed', 'order.cancelled', 'order.delivered' => ['order_id' => 42, 'order_number' => 'EXAMPLE-42', 'grand_total' => '99.00'],
            'payment.succeeded', 'payment.failed' => ['payment_id' => 43, 'invoice_id' => 12, 'order_ids' => [42], 'amount' => '99.00'],
            'payment.refunded' => ['refund_id' => 44, 'payment_id' => 43, 'order_id' => 42, 'amount' => '10.00'],
            'shipment.status_changed' => ['shipment_id' => 45, 'order_id' => 42, 'from_status' => 3, 'to_status' => 4],
            'shipment.dispatched', 'shipment.delivered' => ['shipment_id' => 45, 'order_id' => 42, 'tracking_number' => 'DEMO-45'],
            'inventory.low_stock' => ['inventory_balance_id' => 46, 'variant_id' => 21, 'available' => 2, 'low_stock_threshold' => 2],
            self::REVIEW_PUBLISHED => ['review_id' => 47, 'product_id' => 20, 'revision' => 2, 'rating' => 5, 'is_verified_purchase' => 1],
            'return.approved', 'return.refunded' => ['return_id' => 48, 'order_id' => 42, 'return_number' => 'DEMO-48'],
            'user.registered' => ['user_id' => 49, 'name' => 'Example Customer'],
        };
    }

    public static function isSubscribable(string $event): bool
    {
        return in_array($event, self::SUBSCRIBABLE, true);
    }

    public static function schemaVersion(string $event): int
    {
        return $event === self::REVIEW_PUBLISHED ? self::REVIEW_PUBLICATION_VERSION : self::SCHEMA_VERSION;
    }
}
