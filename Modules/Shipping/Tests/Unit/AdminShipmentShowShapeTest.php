<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Unit;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\Shipping\App\Http\Controllers\Admin\ShipmentController;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\resources\Admin\Shipment\ShipmentResource;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * A DB-free stand-in for a related row. Several of the relations this
 * resource projects are translatable (tenant, vendor, shipping method,
 * shipping zone), and reading `->name` off a real translatable model issues
 * a translations query — which would turn a pure shape assertion into an
 * integration test. The resource only ever reads plain properties and
 * `relationLoaded()`, so a guarded Model carries the fixture exactly.
 */
class ShapeStub extends Model
{
    protected $guarded = [];
}

/**
 * SHIP-OPEN-2 regression coverage (no DB).
 *
 * Admin/ShipmentController overrode indexWith() but never showWith(), so the
 * show payload inherited BaseController's ['tenant'] and was strictly thinner
 * than a list row — the detail page had no order, no customer, no addresses,
 * no labels and no rate quotes to render.
 *
 * These assertions pin (a) the eager-load contract the controller now
 * declares and (b) the projection ShipmentResource emits for it. The resource
 * is exercised through `resolve()`, not `toArray()`, because only `resolve()`
 * strips the `MissingValue` placeholders that `whenLoaded()`/`when()` return
 * — i.e. it is what the HTTP layer actually serializes.
 */
class AdminShipmentShowShapeTest extends TestCase
{
    public function test_show_with_declares_the_full_detail_context(): void
    {
        $with = $this->controllerMethod('showWith');

        foreach ([
            'tenant',
            'vendor',
            'shippingMethod',
            'shippingMethod.shippingZone',
            'events',
            'order',
            'order.currency',
            'order.user',
            'order.invoice',
            'order.addresses',
            'order.items',
            'labels',
            'labels.provider',
            'rateQuotes',
            'rateQuotes.provider',
            'rateQuotes.currency',
            'createdBy',
        ] as $relation) {
            $this->assertContains($relation, $with, "showWith() must eager-load {$relation}");
        }
    }

    public function test_show_with_count_counts_tracking_events(): void
    {
        $this->assertSame(['events'], $this->controllerMethod('showWithCount'));
    }

    public function test_shipment_declares_the_label_and_rate_quote_relations(): void
    {
        $shipment = new Shipment;

        $this->assertSame('shipment_id', $shipment->labels()->getForeignKeyName());
        $this->assertSame('shipment_id', $shipment->rateQuotes()->getForeignKeyName());
    }

    public function test_resource_projects_order_addresses_labels_and_quotes(): void
    {
        $payload = (new ShipmentResource($this->makeShipment()))->resolve(new Request);

        $this->assertSame(['id' => 7, 'name' => 'Acme', 'code' => 'ACME'], $payload['tenant']);
        $this->assertSame(['id' => 3, 'name' => 'Northwind', 'slug' => 'northwind'], $payload['vendor']);

        $this->assertSame('ORD-1001', $payload['order']['order_number']);
        $this->assertSame('USD', $payload['order']['currency']['code']);
        $this->assertSame('Dana Scully', $payload['order']['customer']['name']);
        $this->assertSame('INV-2001', $payload['order']['invoice']['invoice_number']);

        // Money stays a string end-to-end — never a float.
        $this->assertIsString($payload['order']['grand_total']);
        $this->assertSame('150.00', $payload['order']['grand_total']);

        $this->assertSame('Express', $payload['shipping_method']['name']);
        $this->assertSame('DHL', $payload['shipping_method']['carrier']);
        $this->assertSame(3, $payload['shipping_method']['estimated_days']);
        $this->assertSame(['id' => 11, 'name' => 'Gulf'], $payload['shipping_method']['zone']);

        $destination = $payload['destination_address']->toArray(new Request);
        $this->assertSame('shipping', $destination['type']);
        $this->assertSame('Riyadh', $destination['city']);

        $billing = $payload['billing_address']->toArray(new Request);
        $this->assertSame('billing', $billing['type']);

        $this->assertCount(1, $payload['order_items']);

        $label = $payload['labels'][0];
        $this->assertSame('TRK-9', $label['tracking_number']);
        $this->assertSame(['id' => 2, 'code' => 'dhl', 'name' => 'DHL'], $label['provider']);

        $quote = $payload['rate_quotes'][0];
        $this->assertIsString($quote['amount']);
        $this->assertSame('12.50', $quote['amount']);
        $this->assertSame('USD', $quote['currency']['code']);
        $this->assertFalse($quote['is_expired']);

        $this->assertSame(4, $payload['events_count']);
        $this->assertSame(
            ['type' => 'Modules\\Admin\\App\\Models\\Admin', 'id' => 5],
            $payload['created_by'],
        );
    }

    public function test_list_projection_omits_the_detail_only_keys(): void
    {
        // A list row only eager-loads tenant/shippingMethod/vendor/events, so
        // the detail keys must be absent rather than null.
        $shipment = new Shipment;
        $shipment->forceFill(['id' => 1, 'tenant_id' => 7, 'order_id' => 42]);
        $shipment->setRelation('tenant', $this->stub(['id' => 7, 'name' => 'Acme', 'code' => 'ACME']));

        $payload = (new ShipmentResource($shipment))->resolve(new Request);

        foreach ([
            'order',
            'order_items',
            'destination_address',
            'billing_address',
            'labels',
            'rate_quotes',
            'events_count',
            'created_by',
        ] as $key) {
            $this->assertArrayNotHasKey($key, $payload, "{$key} must be omitted when not eager-loaded");
        }
    }

    private function controllerMethod(string $name): array
    {
        $method = new ReflectionMethod(ShipmentController::class, $name);
        $method->setAccessible(true);

        return $method->invoke((new ReflectionClass(ShipmentController::class))->newInstanceWithoutConstructor());
    }

    private function makeShipment(): Shipment
    {
        $shipment = new Shipment;
        $shipment->forceFill([
            'id' => 1,
            'tenant_id' => 7,
            'order_id' => 42,
            'vendor_id' => 3,
            'carrier' => 'DHL',
            'tracking_number' => 'TRK-9',
            'shipping_method_id' => 9,
            'created_by_id' => 5,
            'created_by_type' => 'Modules\\Admin\\App\\Models\\Admin',
            'events_count' => 4,
        ]);

        $shipment->setRelation('tenant', $this->stub(['id' => 7, 'name' => 'Acme', 'code' => 'ACME']));
        $shipment->setRelation('vendor', $this->stub(['id' => 3, 'name' => 'Northwind', 'slug' => 'northwind']));
        $shipment->setRelation('shippingMethod', $this->shippingMethod());
        $shipment->setRelation('order', $this->order());
        $shipment->setRelation('labels', new EloquentCollection([$this->label()]));
        $shipment->setRelation('rateQuotes', new EloquentCollection([$this->rateQuote()]));

        return $shipment;
    }

    private function stub(array $attributes, array $relations = []): ShapeStub
    {
        $stub = new ShapeStub;
        $stub->forceFill($attributes);

        foreach ($relations as $name => $value) {
            $stub->setRelation($name, $value);
        }

        return $stub;
    }

    private function shippingMethod(): ShapeStub
    {
        return $this->stub(
            ['id' => 9, 'name' => 'Express', 'carrier' => 'DHL', 'estimated_days' => 3],
            ['shippingZone' => $this->stub(['id' => 11, 'name' => 'Gulf'])],
        );
    }

    private function order(): ShapeStub
    {
        return $this->stub(
            [
                'id' => 42,
                'order_number' => 'ORD-1001',
                'subtotal' => '140.00',
                'shipping_total' => '10.00',
                'grand_total' => '150.00',
            ],
            [
                'currency' => $this->stub(['id' => 1, 'code' => 'USD', 'symbol' => '$', 'name' => 'US Dollar']),
                'user' => $this->stub([
                    'id' => 21, 'name' => 'Dana Scully', 'email' => 'dana@example.test', 'phone' => '+100',
                ]),
                'invoice' => $this->stub(['id' => 8, 'invoice_number' => 'INV-2001']),
                'addresses' => new EloquentCollection([
                    $this->stub(['id' => 1, 'type' => 'shipping', 'city' => 'Riyadh']),
                    $this->stub(['id' => 2, 'type' => 'billing', 'city' => 'Jeddah']),
                ]),
                'items' => new EloquentCollection([
                    $this->stub([
                        'id' => 501, 'order_id' => 42, 'product_name' => 'Widget',
                        'quantity' => 2, 'unit_price' => '70.00', 'line_total' => '140.00',
                    ]),
                ]),
            ],
        );
    }

    private function label(): ShapeStub
    {
        return $this->stub(
            ['id' => 31, 'shipment_id' => 1, 'tracking_number' => 'TRK-9', 'label_url' => null],
            ['provider' => $this->provider()],
        );
    }

    private function rateQuote(): ShapeStub
    {
        return $this->stub(
            ['id' => 71, 'shipment_id' => 1, 'amount' => '12.50', 'expires_at' => null, 'is_expired' => false],
            [
                'provider' => $this->provider(),
                'currency' => $this->stub(['id' => 1, 'code' => 'USD', 'symbol' => '$']),
            ],
        );
    }

    private function provider(): ShapeStub
    {
        return $this->stub(['id' => 2, 'code' => 'dhl', 'name' => 'DHL']);
    }
}
