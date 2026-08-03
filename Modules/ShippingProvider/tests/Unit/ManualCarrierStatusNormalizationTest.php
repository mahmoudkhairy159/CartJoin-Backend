<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Unit;

use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\ShippingProvider\App\Carriers\ManualCarrier;
use Tests\TestCase;

/**
 * § Cross-module regression from 047-shipping-audit.
 *
 * Before 047, ShipmentEvent.status and Shipment.status were string columns,
 * so ManualCarrier::normalizeTrackingEvent() returning a string slug ('pending',
 * 'delivered', ...) was harmless. After 047 made both columns tinyInt-backed
 * ShipmentStatus enum casts, assigning a string slug raises an uncaught
 * TypeError (raw 500) on every webhook ingest. This carrier now resolves
 * webhook status payloads to ShipmentStatus int values.
 *
 * Written ONLY per the session's standing rule; NOT executed. Re-read against
 * ManualCarrier::normalizeTrackingEvent() + resolveStatus() and the
 * ShipmentStatus enum values.
 */
class ManualCarrierStatusNormalizationTest extends TestCase
{
    private ManualCarrier $carrier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrier = new ManualCarrier;
    }

    public function test_returns_pending_int_for_null_status(): void
    {
        $event = $this->carrier->normalizeTrackingEvent([]);

        $this->assertSame(ShipmentStatus::PENDING->value, $event['status']);
    }

    public function test_maps_numeric_value_unchanged_when_valid(): void
    {
        $event = $this->carrier->normalizeTrackingEvent(['status' => (string) ShipmentStatus::DELIVERED->value]);

        $this->assertSame(ShipmentStatus::DELIVERED->value, $event['status']);
    }

    public function test_maps_delivered_slug_to_enum_value(): void
    {
        $event = $this->carrier->normalizeTrackingEvent(['status' => 'delivered']);

        $this->assertSame(ShipmentStatus::DELIVERED->value, $event['status']);
    }

    public function test_maps_in_transit_slug_variants(): void
    {
        $event = $this->carrier->normalizeTrackingEvent(['status' => 'in_transit']);

        $this->assertSame(ShipmentStatus::IN_TRANSIT->value, $event['status']);
    }

    public function test_unknown_slug_falls_back_to_pending(): void
    {
        $event = $this->carrier->normalizeTrackingEvent(['status' => 'out_for_delivery_unknown']);

        $this->assertSame(ShipmentStatus::PENDING->value, $event['status']);
    }

    public function test_status_is_always_an_int_never_a_string(): void
    {
        $event = $this->carrier->normalizeTrackingEvent(['status' => 'dispatched']);

        $this->assertIsInt($event['status']);
    }
}
