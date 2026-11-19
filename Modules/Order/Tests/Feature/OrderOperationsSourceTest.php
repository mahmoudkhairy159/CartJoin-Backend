<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderOperationsLifecycle;
use Modules\Order\App\Models\OrderOperationsPlacement;
use Modules\Order\App\Services\OrderOperationsProducerContext;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class OrderOperationsSourceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clock(string $time): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time));
        Carbon::setTestNow(CarbonImmutable::parse($time));
    }

    private function setupStore(): array
    {
        Bus::fake();
        $this->clock('2026-11-20T10:00:00Z');
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $buyer = User::factory()->create(['tenant_id' => null]);

        return [$tenant, $buyer, app(OrderOperationsReadInterface::class)];
    }

    public function test_actual_customer_cancellation_after_thirty_days_remains_in_placed_and_event_cohorts(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'vendor_id' => null]);
        $this->clock('2026-12-30T10:00:00Z');
        app(OrderServiceInterface::class)->updateStatus($order, OrderStatus::CANCELLED, $buyer);
        $asOf = CarbonImmutable::parse('2026-12-31T00:00:00Z');
        $placed = $read->placedBatch($tenant->id, null, CarbonImmutable::parse('2026-11-20'), CarbonImmutable::parse('2026-11-21'), $asOf);
        $this->assertCount(1, $placed->rows);
        $this->assertNull($placed->rows[0]['vendor_id']);
        $this->assertSame('customer', $placed->rows[0]['lifecycle'][0]['actor_kind']);
        $this->assertTrue($placed->rows[0]['lifecycle'][0]['handoff_checked_none']);
        $this->assertTrue($placed->rows[0]['coverage']['lifecycle_complete']);
        $events = $read->cancellationBatch($tenant->id, null, CarbonImmutable::parse('2026-12-30'), CarbonImmutable::parse('2026-12-31'), $asOf);
        $this->assertCount(1, $events->rows);
        $this->assertSame($order->id, $events->rows[0]['order_id']);
        $this->assertCount(0, $read->placedBatch($tenant->id, null, CarbonImmutable::parse('2026-12-30'), CarbonImmutable::parse('2026-12-31'), $asOf)->rows);
    }

    public function test_frozen_vendor_filter_precedes_limit_and_history_edits_do_not_rewrite_attribution(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $seller = Vendor::factory()->create();
        $other = Vendor::factory()->create();
        Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'vendor_id' => $other->id]);
        $own = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'vendor_id' => $seller->id]);
        app(OrderServiceInterface::class)->updateStatus($own, OrderStatus::CANCELLED, $buyer);
        DB::table('orders')->where('id', $own->id)->update(['vendor_id' => $other->id]);
        DB::table('order_status_history')->where('order_id', $own->id)->update(['changed_by_type' => 'system', 'changed_by_id' => null]);
        $batch = $read->placedBatch($tenant->id, $seller->id, CarbonImmutable::parse('2026-11-20'), CarbonImmutable::parse('2026-11-21'), CarbonImmutable::parse('2026-11-21'), 0, 1);
        $this->assertCount(1, $batch->rows);
        $this->assertSame($own->id, $batch->rows[0]['order_id']);
        $this->assertSame($seller->id, $batch->rows[0]['vendor_id']);
        $this->assertSame('customer', $batch->rows[0]['lifecycle'][0]['actor_kind']);
        $this->assertFalse($batch->hasMore);
    }

    public function test_later_backdated_cancellation_and_equal_second_boundary_do_not_leak_into_old_snapshot(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $this->clock('2026-11-22T00:00:00Z');
        $order->statusHistory()->create(['tenant_id' => $tenant->id, 'from_status' => 'pending', 'to_status' => 'cancelled',
            'changed_by_type' => 'system', 'created_at' => '2026-11-20 12:00:00']);
        $row = $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-22'))[$order->id];
        $this->assertSame([], $row['lifecycle']);
        $later = $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-23'))[$order->id];
        $this->assertSame('unknown', $later['lifecycle'][0]['actor_kind']);
        $this->assertFalse($later['lifecycle'][0]['handoff_checked_none']);
    }

    public function test_parent_rollback_removes_placement_and_lifecycle_receipts(): void
    {
        [$tenant, $buyer] = $this->setupStore();
        $before = DB::table('order_operations_placements')->count();
        DB::beginTransaction();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        app(OrderServiceInterface::class)->updateStatus($order, OrderStatus::CANCELLED, $buyer);
        $this->assertSame($before + 1, DB::table('order_operations_placements')->count());
        DB::rollBack();
        $this->assertSame($before, DB::table('order_operations_placements')->count());
        $this->assertSame(0, DB::table('order_operations_lifecycle')->count());
    }

    public function test_operational_receipt_models_reject_mutation(): void
    {
        [$tenant, $buyer] = $this->setupStore();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        app(OrderServiceInterface::class)->updateStatus($order, OrderStatus::CANCELLED, $buyer);
        $this->assertInstanceOf(OrderOperationsPlacement::class, OrderOperationsPlacement::query()->firstOrFail());
        $this->expectException(\LogicException::class);
        OrderOperationsLifecycle::query()->firstOrFail()->update(['actor_kind' => 5]);
    }

    public function test_creation_capability_tracks_nested_transaction_lifetime_and_does_not_leak_to_next_transaction(): void
    {
        [$tenant, $buyer] = $this->setupStore();
        $context = app(OrderOperationsProducerContext::class);
        DB::beginTransaction();
        $outer = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $this->assertTrue($context->ownsPlacement($tenant->id, $outer->id));
        DB::beginTransaction();
        $rolledBack = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $this->assertTrue($context->ownsPlacement($tenant->id, $rolledBack->id));
        DB::rollBack();
        $this->assertFalse($context->ownsPlacement($tenant->id, $rolledBack->id));
        $this->assertTrue($context->ownsPlacement($tenant->id, $outer->id));
        DB::commit();
        DB::beginTransaction();
        $this->assertFalse($context->ownsPlacement($tenant->id, $outer->id));
        DB::rollBack();
    }

    public function test_wrong_resolved_tenant_cannot_read_even_an_explicit_order_id(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $foreign = Tenant::factory()->create();
        app(TenantContextInterface::class)->end();
        app(TenantContextInterface::class)->initialize($foreign, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        try {
            $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-21'));
            $this->fail('A conflicting context must reject the read.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
    }

    public function test_actual_failed_payment_producer_alone_records_verified_system_cancellation(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        app(OrderServiceInterface::class)->failOrder($order);
        $row = $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-21'))[$order->id];
        $this->assertSame('system', $row['lifecycle'][0]['actor_kind']);
        $this->assertSame('cancelled', $row['lifecycle'][0]['status']);
        $this->assertTrue($row['lifecycle'][0]['handoff_checked_none']);
        $this->assertTrue($row['coverage']['lifecycle_complete']);
        app(OrderServiceInterface::class)->failOrder($order);
        $this->assertSame(1, DB::table('order_operations_lifecycle')->where('order_id', $order->id)->count());
    }

    public function test_post_rollout_legacy_cancellation_cannot_disappear_from_event_coverage_or_leak_vendor_totals(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $vendor = Vendor::factory()->create();
        $legacy = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id,
            'vendor_id' => $vendor->id, 'placed_at' => '2026-10-01 10:00:00']);
        // Model a pre-rollout order with no forward receipt; this is test fixture setup only.
        DB::table('order_operations_placements')->where('order_id', $legacy->id)->delete();
        app(OrderServiceInterface::class)->updateStatus($legacy, OrderStatus::CANCELLED, $buyer);
        $args = [$tenant->id, null, CarbonImmutable::parse('2026-11-20'), CarbonImmutable::parse('2026-11-21'), CarbonImmutable::parse('2026-11-21')];
        $tenantBatch = $read->cancellationBatch(...$args);
        $this->assertFalse($tenantBatch->coverage['complete']);
        $this->assertSame(1, $tenantBatch->coverage['unknown_population_or_owner']);
        $this->assertSame([], $tenantBatch->rows);
        $args[1] = $vendor->id;
        $vendorBatch = $read->cancellationBatch(...$args);
        $this->assertFalse($vendorBatch->coverage['complete']);
        $this->assertTrue($vendorBatch->coverage['unassigned_scope_events']);
        $this->assertArrayNotHasKey('unknown_population_or_owner', $vendorBatch->coverage);
    }

    public function test_source_migration_reverses_without_removing_orders_and_missing_schema_does_not_block_financial_creation(): void
    {
        [$tenant, $buyer] = $this->setupStore();
        $migration = require base_path('Modules/Order/Database/migrations/2026_11_19_080000_create_order_operations_receipts.php');
        $migration->down();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $this->assertTrue(DB::table('orders')->where('id', $order->id)->exists());
        $migration->up();
        $this->assertSame(0, DB::table('order_operations_placements')->count());
        $this->assertSame(1, (int) DB::table('order_operations_legacy_scopes')->where('tenant_id', $tenant->id)->value('orders'));
        $this->assertTrue(DB::table('orders')->where('id', $order->id)->exists());
    }

    public function test_a_future_declared_placement_never_becomes_a_proven_operational_cohort(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'placed_at' => '2026-11-25 10:00:00']);
        $this->assertNull(DB::table('order_operations_placements')->where('order_id', $order->id)->value('occurred_at'));
        $batch = $read->placedBatch($tenant->id, null, CarbonImmutable::parse('2026-11-25'), CarbonImmutable::parse('2026-11-26'), CarbonImmutable::parse('2026-11-26'));
        $this->assertSame([], $batch->rows);
        $this->assertFalse($batch->coverage['complete']);
        $this->assertSame(1, $batch->coverage['unknown_placement_time']);
    }

    public function test_global_page_keeps_original_cursor_order_when_tenant_batches_are_interleaved(): void
    {
        [$tenant, $buyer, $read] = $this->setupStore();
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->end();
        $a = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $b = Order::factory()->create(['tenant_id' => $other->id, 'user_id' => $buyer->id]);
        $c = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $batch = $read->placedBatch(null, null, CarbonImmutable::parse('2026-11-20'), CarbonImmutable::parse('2026-11-21'), CarbonImmutable::parse('2026-11-21'), 0, 3);
        $this->assertSame([$a->id, $b->id, $c->id], array_column($batch->rows, 'order_id'));
        $this->assertSame($c->id, $batch->nextAfterId);
        $this->assertFalse($batch->hasMore);
    }
}
