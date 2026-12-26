<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class ShipmentEvidenceTest extends TestCase
{
    use RefreshDatabase { beginDatabaseTransaction as private beginOriginalDatabaseTransaction; }

    private Tenant $tenant;

    private Shipment $shipment;

    private CarrierObservationInterface $observations;

    public function beginDatabaseTransaction(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginOriginalDatabaseTransaction();
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = OFF'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => null,
            'currency_id' => Currency::factory()->create()->id, 'placed_at' => now()->subDay()]);
        $this->shipment = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'vendor_id' => $order->vendor_id, 'status' => ShipmentStatus::PENDING]);
        $this->observations = app(CarrierObservationInterface::class);
    }

    private function observation(array $overrides = []): VerifiedCarrierObservation
    {
        return new VerifiedCarrierObservation(...[...[
            'tenantId' => (int) $this->tenant->id, 'shipmentId' => (int) $this->shipment->id,
            'providerId' => 10, 'receiptId' => 20, 'eventKey' => hash('sha256', 'event-one'),
            'payloadHash' => hash('sha256', 'signed-producer-payload'), 'status' => ShipmentStatus::DELIVERED,
            'occurredAt' => CarbonImmutable::now('UTC')->subMinute()->startOfSecond(), 'isTest' => false,
        ], ...$overrides]);
    }

    #[TestWith([ShipmentFulfillmentEvidence::class])]
    #[TestWith([ShipmentEvent::class])]
    #[TestWith([Shipment::class])]
    public function test_required_carrier_writes_roll_back_together_and_the_observation_can_be_retried(string $model): void
    {
        $observation = $this->observation();
        $veto = true;
        $model::saving(static function () use (&$veto): bool {
            return ! $veto;
        });
        try {
            $this->observations->recordCarrier($observation);
            self::fail('All writes are required to accept this observation.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString(class_basename($model), $e->getMessage());
        }
        self::assertSame(ShipmentStatus::PENDING, $this->shipment->fresh()->status);
        self::assertSame(0, ShipmentFulfillmentEvidence::query()->count());
        self::assertSame(0, ShipmentEvent::query()->count());
        $veto = false;
        $receipt = $this->observations->recordCarrier($observation);
        self::assertTrue($receipt->is($this->observations->recordCarrier($observation)));
        self::assertSame(ShipmentStatus::DELIVERED, $this->shipment->fresh()->status);
        self::assertSame(1, ShipmentEvent::query()->count());
    }

    public function test_identical_replay_returns_the_original_evidence_and_recorded_time(): void
    {
        $observation = $this->observation();
        $first = $this->observations->recordCarrier($observation);
        $this->travel(5)->minutes();
        $replay = $this->observations->recordCarrier($observation);
        self::assertSame($first->id, $replay->id);
        self::assertTrue($first->recorded_at->equalTo($replay->recorded_at));
        self::assertSame(1, ShipmentFulfillmentEvidence::count());
        self::assertFalse($replay->is_test);
        self::assertSame(ShipmentEvidenceSource::AUTHENTICATED_CARRIER, $replay->source);
    }

    public function test_changed_replay_cannot_replace_status_timestamp_or_test_provenance(): void
    {
        $original = $this->observation();
        $this->observations->recordCarrier($original);
        $changed = $this->observation(['occurredAt' => $original->occurredAt, 'isTest' => true]);
        $this->expectException(\DomainException::class);
        $this->observations->recordCarrier($changed);
    }

    public function test_source_keys_are_separate_for_different_verified_producers(): void
    {
        $this->observations->recordCarrier($this->observation());
        $this->observations->recordCarrier($this->observation(['providerId' => 11]));
        self::assertSame(2, ShipmentFulfillmentEvidence::count());
    }

    public function test_wrong_store_reference_is_not_found_even_inside_the_trusted_port(): void
    {
        $other = Tenant::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        $this->observations->recordCarrier($this->observation(['tenantId' => (int) $other->id]));
    }

    public function test_a_future_time_is_rejected_before_creating_evidence(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->observations->recordCarrier($this->observation(['occurredAt' => CarbonImmutable::now()->addMinute()]));
    }

    public function test_verified_delivery_retains_earlier_dispatch_and_rejects_a_conflicting_terminal_scan(): void
    {
        $this->observations->recordCarrier($this->observation());
        $this->observations->recordCarrier($this->observation(['status' => ShipmentStatus::DISPATCHED,
            'eventKey' => hash('sha256', 'prior-dispatch'), 'occurredAt' => CarbonImmutable::now('UTC')->subHour()]));
        self::assertNull($this->observations->recordCarrier($this->observation(['status' => ShipmentStatus::RETURNED,
            'eventKey' => hash('sha256', 'contradictory-return'), 'occurredAt' => CarbonImmutable::now('UTC')])));

        $parcel = $this->shipment->refresh();
        self::assertSame(ShipmentStatus::DELIVERED, $parcel->status);
        self::assertSame(ShipmentStatus::DELIVERED, $parcel->verified_status);
        self::assertNotNull($parcel->shipped_at);
        self::assertNotNull($parcel->delivered_at);
        self::assertSame(2, ShipmentFulfillmentEvidence::count());
        $this->assertDatabaseHas('shipment_delivery_exceptions', ['shipment_id' => $parcel->id, 'state' => 10]);
    }

    public function test_a_past_observation_does_not_automatically_move_an_order_or_forge_a_manual_actor(): void
    {
        $order = Order::findOrFail($this->shipment->order_id);
        $before = [$order->status, $order->payment_status, $order->shipping_status];
        $row = $this->observations->recordCarrier($this->observation());
        $order->refresh();
        self::assertSame($before, [$order->status, $order->payment_status, $order->shipping_status]);
        self::assertNull($row->actor_id);
        self::assertNull($row->actor_type);
        self::assertSame('carrier:10:receipt:20', $row->source_reference);
        self::assertSame(0, $order->statusHistory()->count());
    }

    public function test_database_rejects_evidence_bound_to_another_order(): void
    {
        $row = $this->observations->recordCarrier($this->observation());
        $other = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => null,
            'currency_id' => Order::findOrFail($this->shipment->order_id)->currency_id]);
        $attributes = [...$row->getAttributes(), 'order_id' => $other->id, 'source_key' => hash('sha256', 'new-key')];
        unset($attributes['id']);
        $this->expectException(QueryException::class);
        DB::table('shipment_fulfillment_evidence')->insert($attributes);
    }

    public function test_evidence_migration_down_keeps_existing_orders_and_parcels(): void
    {
        $this->observations->recordCarrier($this->observation());
        $migration = require base_path('Modules/Order/Database/migrations/2026_11_18_200000_create_shipment_fulfillment_evidence_table.php');
        $migration->down();
        self::assertFalse(Schema::hasTable('shipment_fulfillment_evidence'));
        $this->assertDatabaseHas('shipments', ['id' => $this->shipment->id]);
        $this->assertDatabaseHas('orders', ['id' => $this->shipment->order_id]);
        $migration->up();
        self::assertTrue(Schema::hasTable('shipment_fulfillment_evidence'));
    }
}
