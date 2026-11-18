<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\PackingManifestAction;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvent;
use Modules\Shipping\App\Models\ShipmentFulfillmentManifest;
use Modules\Shipping\App\Models\ShipmentItemAllocation;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class ShipmentManifestSchemaTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as private beginOriginalDatabaseTransaction;
    }

    private Tenant $tenant;

    private Order $order;

    private Shipment $shipment;

    private OrderItem $item;

    private ShipmentFulfillmentManifest $manifest;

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
        $currency = Currency::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => null, 'currency_id' => $currency->id]);
        $this->shipment = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id, 'status' => 1]);
        $this->item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'product_id' => null, 'variant_id' => null, 'quantity' => 3]);
        $this->manifest = ShipmentFulfillmentManifest::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id]);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function allocation(array $overrides = []): ShipmentItemAllocation
    {
        return ShipmentItemAllocation::create(array_replace(['tenant_id' => $this->tenant->id,
            'order_id' => $this->order->id, 'manifest_id' => $this->manifest->id,
            'shipment_id' => $this->shipment->id, 'order_item_id' => $this->item->id, 'quantity' => 2], $overrides));
    }

    private function receipt(array $overrides = []): ShipmentFulfillmentEvent
    {
        return ShipmentFulfillmentEvent::create(array_replace(['tenant_id' => $this->tenant->id,
            'order_id' => $this->order->id, 'manifest_id' => $this->manifest->id,
            'action' => PackingManifestAction::SAVED, 'actor_type' => FulfillmentActorType::TENANT,
            'actor_id' => 1, 'result_revision' => 2, 'idempotency_key' => (string) Str::uuid(),
            'payload_hash' => str_repeat('a', 64), 'snapshot' => ['allocations' => []],
            'message' => 'Saved this synthetic packing draft.', 'occurred_at' => now()], $overrides));
    }

    public function test_draft_allocation_does_not_invent_a_seal_or_shipment_evidence(): void
    {
        $allocation = $this->allocation();
        self::assertSame(2, $allocation->quantity);
        self::assertSame(PackingManifestState::DRAFT, $this->manifest->fresh()->status);
        self::assertSame(1, $this->manifest->fresh()->revision);
        self::assertNull($this->manifest->fresh()->sealed_at);
        self::assertNull($this->manifest->fresh()->sealed_snapshot);
        self::assertNull($this->shipment->fresh()->shipped_at);
        self::assertNull($this->shipment->fresh()->voided_at);
        self::assertSame(0, ShipmentFulfillmentEvent::count());
    }

    public function test_database_rejects_a_manifest_for_another_stores_order(): void
    {
        $other = Tenant::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('shipment_fulfillment_manifests')->insert(['tenant_id' => $other->id, 'order_id' => $this->order->id]);
    }

    public function test_database_rejects_allocating_another_orders_item(): void
    {
        $other = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => null, 'currency_id' => $this->order->currency_id]);
        $foreign = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $other->id, 'product_id' => null, 'variant_id' => null]);
        $this->expectException(QueryException::class);
        $this->allocation(['order_item_id' => $foreign->id]);
    }

    public function test_database_rejects_allocating_to_another_orders_parcel(): void
    {
        $other = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => null, 'currency_id' => $this->order->currency_id]);
        $foreign = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $other->id, 'status' => 1]);
        $this->expectException(QueryException::class);
        $this->allocation(['shipment_id' => $foreign->id]);
    }

    public function test_a_packing_receipt_cannot_be_rewritten(): void
    {
        $receipt = $this->receipt();
        $this->expectException(\LogicException::class);
        $receipt->update(['message' => 'Erase the original packing evidence.']);
    }

    public function test_a_packing_receipt_cannot_be_deleted(): void
    {
        $receipt = $this->receipt();
        $this->expectException(\LogicException::class);
        $receipt->delete();
    }

    public function test_database_rejects_duplicate_receipt_revisions(): void
    {
        $this->receipt();
        $this->expectException(QueryException::class);
        $this->receipt();
    }

    public function test_packing_migration_reverses_without_removing_purchased_records(): void
    {
        $this->allocation();
        $this->receipt();
        $migration = require base_path('Modules/Shipping/Database/migrations/2026_11_18_090000_create_shipment_fulfillment_manifests.php');
        $evidenceMigration = require base_path('Modules/Shipping/Database/migrations/2026_11_18_200000_create_shipment_fulfillment_evidence_table.php');
        // Reverse consumers before their composite owner indexes, as the migrator does.
        $evidenceMigration->down();
        $migration->down();
        self::assertFalse(Schema::hasTable('shipment_fulfillment_manifests'));
        self::assertFalse(Schema::hasTable('shipment_item_allocations'));
        self::assertFalse(Schema::hasTable('shipment_fulfillment_events'));
        self::assertFalse(Schema::hasColumn('shipments', 'voided_at'));
        $this->assertDatabaseHas('orders', ['id' => $this->order->id]);
        $this->assertDatabaseHas('order_items', ['id' => $this->item->id, 'quantity' => 3]);
        $this->assertDatabaseHas('shipments', ['id' => $this->shipment->id]);
        $migration->up();
        $evidenceMigration->up();
        self::assertTrue(Schema::hasTable('shipment_fulfillment_manifests'));
    }
}
