<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\Contracts\HistoricalDispatchReadInterface;
use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Enums\PackingManifestAction;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvent;
use Modules\Shipping\App\Models\ShipmentFulfillmentManifest;
use Modules\Shipping\App\Repositories\HistoricalDispatchRepository;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

final class HistoricalDispatchReadTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    public function test_repository_excludes_second_precision_evidence_and_seals_at_exact_cutoff(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19 12:00:00', 'UTC'));
        $tenant = $this->tenantInContext();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => null,
            'currency_id' => Currency::factory()->create()->id, 'placed_at' => now()->subHour()]);
        $parcel = Shipment::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'vendor_id' => $order->vendor_id,
            'status' => ShipmentStatus::PENDING]);
        app(CarrierObservationInterface::class)->recordCarrier(new VerifiedCarrierObservation(
            tenantId: (int) $tenant->id, shipmentId: (int) $parcel->id, providerId: 10, receiptId: 20,
            eventKey: hash('sha256', 'historical-cutoff'), payloadHash: hash('sha256', 'verified-cutoff'),
            status: ShipmentStatus::DISPATCHED, occurredAt: CarbonImmutable::now('UTC')->subMinute(), isTest: false));
        $manifest = ShipmentFulfillmentManifest::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'status' => 1, 'revision' => 1]);
        ShipmentFulfillmentEvent::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'manifest_id' => $manifest->id,
            'action' => PackingManifestAction::SEALED, 'actor_type' => 1, 'actor_id' => null, 'result_revision' => 2,
            'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64), 'snapshot' => [],
            'message' => 'Known server recording boundary', 'occurred_at' => now()]);
        $repository = app(HistoricalDispatchRepository::class);
        $before = $repository->forOrder((int) $tenant->id, (int) $order->id, CarbonImmutable::now('UTC'));
        self::assertSame([], $before['events']);
        self::assertSame([], $before['evidence']);
        $after = $repository->forOrder((int) $tenant->id, (int) $order->id, CarbonImmutable::now('UTC')->addSecond());
        self::assertCount(1, $after['events']);
        self::assertCount(1, $after['evidence']);
        self::assertTrue($after['complete']);
        self::assertSame([], $repository->forOrder((int) $tenant->id, (int) $order->id + 100,
            CarbonImmutable::now('UTC')->addSecond())['evidence']);
    }

    public function test_service_rejects_conflicting_tenant_before_any_order_source_read(): void
    {
        $tenant = $this->tenantInContext();
        $this->expectException(HttpException::class);
        app(HistoricalDispatchReadInterface::class)->forOrders((int) $tenant->id + 100, [1], CarbonImmutable::now('UTC'));
    }

    public function test_service_is_bounded_and_retained_reads_do_not_write(): void
    {
        $tenant = $this->tenantInContext();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => null,
            'currency_id' => Currency::factory()->create()->id]);
        $before = DB::table('order_operations_placements')->count();
        $rows = app(HistoricalDispatchReadInterface::class)->forOrders((int) $tenant->id, [(int) $order->id],
            CarbonImmutable::now('UTC')->addSecond());
        self::assertSame('incomplete', $rows[$order->id]['state']);
        self::assertSame('unknown', $rows[$order->id]['handoff_state']);
        self::assertSame($before, DB::table('order_operations_placements')->count());
        $this->expectException(\InvalidArgumentException::class);
        app(HistoricalDispatchReadInterface::class)->forOrders((int) $tenant->id, range(1, 201), CarbonImmutable::now('UTC'));
    }
}
