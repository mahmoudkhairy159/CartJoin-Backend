<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\PhysicalTestProvenanceReadInterface;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class PhysicalTestProvenanceReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_backdated_test_history_is_known_only_after_its_actual_recording_time(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => null]);
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        DB::table('order_status_history')->insert(['tenant_id' => $tenant->id, 'order_id' => $order->id,
            'to_status' => OrderStatusCode::SHIPPED->value, 'is_test' => 1,
            'occurred_at' => '2026-09-11 10:00:00', 'created_at' => '2026-11-20 10:00:00']);
        $read = app(PhysicalTestProvenanceReadInterface::class);

        $this->assertSame([], $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-19T00:00:00Z')));
        $this->assertSame([], $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-20T10:00:00Z')));
        $this->assertSame([$order->id], $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-21T00:00:00Z')));
    }

    public function test_tenant_scope_and_observed_receipts_do_not_rely_on_mutable_order_state(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => null]);
        $own = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $foreign = Order::factory()->create(['tenant_id' => $other->id, 'user_id' => $buyer->id]);
        foreach ([$own, $foreign] as $order) {
            DB::table('order_fulfillment_receipts')->insert(['tenant_id' => $order->tenant_id, 'order_id' => $order->id,
                'target_status' => OrderStatusCode::SHIPPED->value, 'manifest_reference' => 1, 'manifest_revision' => 1,
                'proof_hash' => str_repeat('a', 64), 'items_hash' => str_repeat('b', 64), 'quantity_snapshot' => '[]',
                'is_test' => 1, 'occurred_at' => '2026-09-10 10:00:00', 'recorded_at' => '2026-11-20 10:00:00']);
        }
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $read = app(PhysicalTestProvenanceReadInterface::class);
        $this->assertSame([], $read->forOrders($tenant->id, [$own->id, $foreign->id], CarbonImmutable::parse('2026-11-19T00:00:00Z')));
        $this->assertSame([$own->id], $read->forOrders($tenant->id, [$own->id, $foreign->id], CarbonImmutable::parse('2026-11-21T00:00:00Z')));
        app(TenantContextInterface::class)->end();
        $this->assertSame([$foreign->id], $read->forOrders($other->id, [$own->id, $foreign->id], CarbonImmutable::parse('2026-11-21T00:00:00Z')));
    }

    public function test_retained_named_shipping_history_is_recognized_alongside_numeric_codes(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => null]);
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        DB::table('order_status_history')->insert(['tenant_id' => $tenant->id, 'order_id' => $order->id,
            'to_status' => 'delivered', 'is_test' => 1, 'created_at' => '2026-11-18 10:00:00']);

        $this->assertSame([$order->id], app(PhysicalTestProvenanceReadInterface::class)
            ->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-19T00:00:00Z')));
    }
}
