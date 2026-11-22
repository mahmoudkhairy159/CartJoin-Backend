<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Unit;

use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus as GatewayPaymentStatus;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Models\Payment;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Events\ReviewPublished;
use Modules\Review\App\Models\Review;
use Modules\Webhook\App\Support\WebhookEventSerializer;
use Tests\TestCase;

final class WebhookEventSerializerTest extends TestCase
{
    public function test_review_publication_is_revision_bound_and_uses_only_publication_fields(): void
    {
        $review = (new Review)->forceFill([
            'id' => 35,
            'tenant_id' => 7,
            'product_id' => 12,
            'user_id' => 101,
            'order_item_id' => 123,
            'title' => 'Customer feedback',
            'body' => 'Free text',
            'rating' => 4,
            'status' => ReviewStatus::APPROVED,
            'is_verified_purchase' => true,
            'revision' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $event = new ReviewPublished($review);
        $serializer = new WebhookEventSerializer;

        [$published] = $serializer->serialize($event);
        self::assertSame('review:35:published:v2:2', $published['event_key']);
        self::assertSame(7, $published['tenant_id']);
        self::assertSame([
            'review_id' => 35,
            'product_id' => 12,
            'revision' => 2,
            'rating' => 4,
            'is_verified_purchase' => 1,
        ], $published['data']);

        $review->forceFill(['revision' => 3, 'status' => ReviewStatus::PENDING]);
        self::assertSame([], $serializer->serialize($event));
        $review->status = ReviewStatus::APPROVED;
        self::assertSame([], $serializer->serialize($event));
    }

    public function test_fulfillment_event_uses_its_frozen_snapshot_instead_of_later_model_state(): void
    {
        $order = (new Order)->forceFill(['id' => 44, 'tenant_id' => 7, 'user_id' => 9, 'order_number' => 'ORD-44',
            'status' => OrderStatus::CANCELLED, 'payment_status' => PaymentStatus::REFUNDED,
            'shipping_status' => ShippingStatus::RETURNED, 'currency_id' => 1, 'grand_total' => '25.00',
            'updated_at' => '2026-11-18 11:00:00']);
        $snapshot = ['tenant_id' => 7, 'order_id' => 44, 'status' => 'processing', 'payment_status' => 'paid',
            'shipping_status' => 'processing', 'recorded_at' => '2026-11-18T09:00:00+00:00', 'private_note' => 'never expose'];
        $event = new OrderStatusChanged($order, OrderStatus::CONFIRMED, OrderStatus::PROCESSING,
            null, null, null, false, $snapshot);
        $serialized = (new WebhookEventSerializer)->serialize($event)[0];
        self::assertSame('processing', $serialized['data']['status']);
        self::assertSame('paid', $serialized['data']['payment_status']);
        self::assertSame('processing', $serialized['data']['shipping_status']);
        self::assertSame('2026-11-18T09:00:00+00:00', $serialized['occurred_at']->format(DATE_ATOM));
        self::assertArrayNotHasKey('private_note', $serialized['data']);
        self::assertArrayNotHasKey('tenant_id', $serialized['data']);
    }

    public function test_fulfillment_snapshot_cannot_change_event_ownership(): void
    {
        $order = (new Order)->forceFill(['id' => 44, 'tenant_id' => 7]);
        $event = new OrderDelivered($order, false, null, ['tenant_id' => 8, 'order_id' => 44]);
        $this->expectException(\InvalidArgumentException::class);
        (new WebhookEventSerializer)->serialize($event);
    }

    public function test_order_payload_is_tenant_scoped_allowlisted_and_deterministic(): void
    {
        $order = new Order;
        $order->forceFill([
            'id' => 44, 'tenant_id' => 7, 'user_id' => 9, 'order_number' => 'ORD-44',
            'status' => OrderStatus::PENDING, 'payment_status' => PaymentStatus::PENDING,
            'shipping_status' => ShippingStatus::PENDING, 'currency_id' => 1,
            'grand_total' => '25.00', 'notes' => 'must never leak', 'placed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $serialized = (new WebhookEventSerializer)->serialize(new OrderPlaced($order))[0];

        self::assertSame('order.placed', $serialized['event_type']);
        self::assertSame(7, $serialized['tenant_id']);
        self::assertSame('order:44:order.placed', $serialized['event_key']);
        self::assertArrayNotHasKey('notes', $serialized['data']);
        self::assertArrayNotHasKey('tenant_id', $serialized['data']);
    }

    /**
     * A legacy single-order payment: `order_id` is the int id, `invoice_id`
     * is null (never 0), and `order_ids` is exactly `[order_id]` — resolved
     * from the column, without touching the database.
     */
    public function test_single_order_payment_payload_emits_int_order_id_null_invoice_id_and_order_ids(): void
    {
        $payment = new Payment;
        $payment->forceFill([
            'id' => 12, 'tenant_id' => 7, 'order_id' => 44, 'invoice_id' => null,
            'provider' => PaymentGatewayProvider::COD, 'amount' => '25.00', 'currency_id' => 1,
            'status' => GatewayPaymentStatus::PAID, 'paid_at' => now(),
            'proof_path' => 'must never leak', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $serialized = (new WebhookEventSerializer)->serialize(new PaymentSucceeded($payment))[0];

        self::assertSame('payment.succeeded', $serialized['event_type']);
        self::assertSame(7, $serialized['tenant_id']);
        self::assertSame('payment:12:payment.succeeded', $serialized['event_key']);
        self::assertSame(44, $serialized['data']['order_id']);
        self::assertNull($serialized['data']['invoice_id']);
        self::assertSame([44], $serialized['data']['order_ids']);
        self::assertArrayNotHasKey('proof_path', $serialized['data']);
        self::assertArrayNotHasKey('tenant_id', $serialized['data']);
    }

    /**
     * 079-multi-vendor-checkout: an invoice-level payment has no single
     * order — `order_id` must be emitted as null, never coerced to 0, and
     * `invoice_id` carries the umbrella invoice. (`order_ids` for this shape
     * needs the database; it is covered by the Payment feature suite.)
     */
    public function test_invoice_level_payment_payload_emits_null_order_id_and_int_invoice_id(): void
    {
        $payment = new class extends Payment
        {
            public function affectedOrderIds(): array
            {
                return [101, 102, 103];
            }
        };
        $payment->forceFill([
            'id' => 13, 'tenant_id' => 7, 'order_id' => null, 'invoice_id' => 55,
            'provider' => PaymentGatewayProvider::PAYMOB, 'amount' => '300.00', 'currency_id' => 1,
            'status' => GatewayPaymentStatus::PAID, 'paid_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $serialized = (new WebhookEventSerializer)->serialize(new PaymentSucceeded($payment))[0];

        self::assertNull($serialized['data']['order_id']);
        self::assertSame(55, $serialized['data']['invoice_id']);
        self::assertSame([101, 102, 103], $serialized['data']['order_ids']);
        self::assertSame('300.00', $serialized['data']['amount']);
    }
}
