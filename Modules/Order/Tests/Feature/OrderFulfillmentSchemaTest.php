<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class OrderFulfillmentSchemaTest extends TestCase
{
    use RefreshDatabase { beginDatabaseTransaction as private beginOriginalDatabaseTransaction; }

    private Order $order;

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
        $this->order = Order::factory()->create(['tenant_id' => Tenant::factory()->create()->id,
            'user_id' => null, 'vendor_id' => null, 'currency_id' => Currency::factory()->create()->id]);
    }

    private function attributes(): array
    {
        return ['tenant_id' => $this->order->tenant_id, 'order_id' => $this->order->id, 'target_status' => 3,
            'manifest_reference' => 1, 'manifest_revision' => 2, 'proof_hash' => str_repeat('a', 64),
            'items_hash' => str_repeat('b', 64), 'quantity_snapshot' => json_encode([['id' => 1, 'quantity' => 1]]),
            'is_test' => 1, 'occurred_at' => null, 'recorded_at' => now()];
    }

    public function test_database_rejects_receipt_for_another_tenants_order(): void
    {
        $attributes = $this->attributes();
        $attributes['tenant_id'] = Tenant::factory()->create()->id;
        $this->expectException(QueryException::class);
        DB::table('order_fulfillment_receipts')->insert($attributes);
    }

    public function test_a_phase_can_be_recorded_only_once(): void
    {
        DB::table('order_fulfillment_receipts')->insert($this->attributes());
        $this->expectException(QueryException::class);
        DB::table('order_fulfillment_receipts')->insert($this->attributes());
    }

    public function test_history_cannot_reference_another_orders_fulfillment_receipt(): void
    {
        $id = DB::table('order_fulfillment_receipts')->insertGetId($this->attributes());
        $other = Order::factory()->create(['tenant_id' => $this->order->tenant_id, 'currency_id' => $this->order->currency_id,
            'user_id' => null, 'vendor_id' => null]);
        $this->expectException(QueryException::class);
        DB::table('order_status_history')->insert(['tenant_id' => $other->tenant_id, 'order_id' => $other->id,
            'from_status' => 'confirmed', 'to_status' => 'processing', 'fulfillment_receipt_id' => $id, 'created_at' => now()]);
    }

    public function test_retained_receipt_cannot_be_deleted_through_the_model(): void
    {
        $id = DB::table('order_fulfillment_receipts')->insertGetId($this->attributes());
        $this->expectException(\DomainException::class);
        OrderFulfillmentReceipt::query()->findOrFail($id)->delete();
    }

    public function test_reversal_preserves_orders_items_and_legacy_history(): void
    {
        $counts = fn () => array_map(fn ($table) => DB::table($table)->count(), ['orders', 'order_items', 'order_status_history']);
        $before = $counts();
        $migration = require module_path('Order', 'Database/migrations/2026_11_18_210000_create_order_fulfillment_receipts_table.php');
        $publications = require module_path('Order', 'Database/migrations/2026_11_18_230000_create_order_fulfillment_publications_table.php');
        $snapshots = require module_path('Order', 'Database/migrations/2026_11_18_235000_add_fulfillment_event_snapshot.php');
        try {
            $snapshots->down();
            $publications->down();
            $migration->down();
            self::assertFalse(Schema::hasTable('order_fulfillment_receipts'));
            self::assertFalse(Schema::hasColumn('order_status_history', 'fulfillment_receipt_id'));
            self::assertSame($before, $counts());
        } finally {
            if (! Schema::hasTable('order_fulfillment_receipts')) {
                $migration->up();
            }
            if (! Schema::hasTable('order_fulfillment_publications')) {
                $publications->up();
            }
            if (! Schema::hasColumn('order_fulfillment_receipts', 'event_snapshot')) {
                $snapshots->up();
            }
        }
    }

    public function test_a_publication_cannot_reference_another_tenants_receipt(): void
    {
        $receipt = DB::table('order_fulfillment_receipts')->insertGetId($this->attributes());
        $other = Tenant::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('order_fulfillment_publications')->insert(['tenant_id' => $other->id,
            'order_id' => $this->order->id, 'receipt_id' => $receipt]);
    }

    public function test_publication_is_unique_for_its_receipt(): void
    {
        $receipt = DB::table('order_fulfillment_receipts')->insertGetId($this->attributes());
        $row = ['tenant_id' => $this->order->tenant_id, 'order_id' => $this->order->id, 'receipt_id' => $receipt];
        DB::table('order_fulfillment_publications')->insert($row);
        $this->expectException(QueryException::class);
        DB::table('order_fulfillment_publications')->insert($row);
    }

    public function test_publication_reversal_retains_the_immutable_source_receipt(): void
    {
        $receipt = DB::table('order_fulfillment_receipts')->insertGetId($this->attributes());
        DB::table('order_fulfillment_publications')->insert(['tenant_id' => $this->order->tenant_id,
            'order_id' => $this->order->id, 'receipt_id' => $receipt]);
        $migration = require module_path('Order', 'Database/migrations/2026_11_18_230000_create_order_fulfillment_publications_table.php');
        try {
            $migration->down();
            self::assertFalse(Schema::hasTable('order_fulfillment_publications'));
            self::assertSame(1, OrderFulfillmentReceipt::query()->whereKey($receipt)->count());
            self::assertSame(1, Order::query()->whereKey($this->order->id)->count());
        } finally {
            $migration->up();
        }
    }
}
