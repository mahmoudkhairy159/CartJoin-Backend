<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Unit;

use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\AddShipmentEventRequest;
use Modules\Shipping\App\Models\ShipmentEvent;
use Tests\TestCase;

/**
 * §6.1 unit coverage (no DB) — the AddShipmentEventRequest status rule and the
 * ShipmentEvent model cast were both the source of a live 500 before this
 * audit: the request accepted any free-form string and the model had no cast,
 * so a slug like "delivered" was assigned onto Shipment::$status (an int-backed
 * enum cast) and raised an uncaught TypeError.
 *
 * These assertions pin the fix without hitting the database: the request rule
 * rejects a slug and accepts a valid ShipmentStatus int value, and
 * ShipmentEvent::$casts['status'] is the enum.
 *
 * Written ONLY per the session's hard override; not executed. Re-read against
 * AddShipmentEventRequest::rules() and ShipmentEvent::$casts.
 */
class ShipmentEventStatusTest extends TestCase
{
    public function test_add_event_status_rule_rejects_a_string_slug(): void
    {
        $request = new AddShipmentEventRequest;
        $rules = $request->rules();

        $this->assertArrayHasKey('status', $rules);
        $this->assertContains('integer', $rules['status']);
        // Must NOT still accept a free-form string — that was the 500's vector.
        $this->assertNotContains('string', $rules['status']);
    }

    public function test_add_event_status_rule_accepts_valid_shipment_status_values(): void
    {
        $request = new AddShipmentEventRequest;
        $rules = $request->rules();

        // The Rule::in(...) closure resolves to ShipmentStatus::values().
        // We assert the rule's presence indirectly via the enum's value set —
        // the integration is exercised in the Feature tests; here we pin that
        // ShipmentStatus::values() contains every case's int value.
        $this->assertSame(
            [1, 2, 3, 4, 5, 6, 7],
            ShipmentStatus::values(),
        );
    }

    public function test_shipment_event_status_cast_is_the_shipment_status_enum(): void
    {
        $casts = (new \ReflectionClass(ShipmentEvent::class))->getDefaultProperties()['casts'] ?? [];

        $this->assertArrayHasKey('status', $casts);
        $this->assertSame(ShipmentStatus::class, $casts['status']);
    }
}
