<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Unit;

use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Models\Order;
use Modules\Webhook\App\Support\WebhookEventSerializer;
use PHPUnit\Framework\TestCase;

final class WebhookEventSerializerTest extends TestCase
{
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
}
