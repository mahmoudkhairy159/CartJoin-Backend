<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\MarketplaceOps\App\Contracts\OperationsServiceInterface;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetProjectorInterface;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
use Modules\Reports\App\Contracts\OrderOperationsAggregateInterface;
use Modules\Reports\App\Contracts\OrderOperationsReportServiceInterface;
use Modules\Reports\App\Models\OrderOperationsGeneration;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\PackingManifestServiceInterface;
use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\FulfillmentProjectionRequest;
use Modules\Shipping\App\Models\Shipment;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/** Real retained owner ports + actual OrderService cancellation; no report-source doubles. */
final class OrderOperationsRetainedFactsTest extends TestCase
{
    use RefreshDatabase;

    private function setupSource(): array
    {
        Bus::fake();
        $rollout = DB::table('order_operations_rollout')->where('id', 1)->value('recorded_at');
        $start = CarbonImmutable::parse($rollout, 'UTC')->startOfDay()->addDay()->setTime(10, 0);
        $this->travelTo($start);
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $buyer = User::factory()->create(['tenant_id' => null]);

        return [$tenant, $buyer, $start];
    }

    private function createOrder(Tenant $tenant, User $buyer, ?int $vendor = null): Order
    {
        return Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'vendor_id' => $vendor,
            'subtotal' => '100.00', 'tax_total' => '0.00', 'shipping_total' => '0.00', 'grand_total' => '100.00']);
    }

    private function report(?int $tenant, ?int $vendor, CarbonImmutable $day, CarbonImmutable $cutoff): array
    {
        $this->travelTo($cutoff->addHour());

        return app(OrderOperationsAggregateInterface::class)->generateAt($tenant, $vendor, $day->toDateString(), $day->toDateString(), $cutoff->startOfDay()->toDateTimeString());
    }

    public function test_actual_first_party_and_vendor_populations_include_late_cancellation_and_exclude_trusted_tests(): void
    {
        [$tenant, $buyer, $start] = $this->setupSource();
        $seller = Vendor::factory()->create();
        $own = $this->createOrder($tenant, $buyer);
        $this->createOrder($tenant, $buyer, $seller->id);
        config(['reports.operations_source_is_test' => true]);
        $this->createOrder($tenant, $buyer, $seller->id);
        config(['reports.operations_source_is_test' => false]);
        $this->travelTo($start->addDays(40));
        app(OrderServiceInterface::class)->updateStatus($own, OrderStatus::CANCELLED, $buyer);
        // Editable legacy/history state cannot replace original retained lifecycle or actor attribution.
        DB::table('orders')->where('id', $own->id)->update(['status' => 1]);
        DB::table('order_status_history')->where('order_id', $own->id)->update(['changed_by_type' => 'system', 'changed_by_id' => null]);
        $data = $this->report($tenant->id, null, $start, $start->addDays(42)->startOfDay());
        self::assertSame(2, $data['population']['orders']);
        self::assertSame(1, $data['population']['first_party_orders']);
        self::assertSame(1, $data['population']['vendor_orders']);
        self::assertSame(1, $data['cancellation']['cancelled_orders']);
        self::assertSame('50.00', $data['cancellation']['observed_share_pct']);
        self::assertSame(1, $data['cancellation']['actor_counts']['customer']);
        self::assertSame(0, $data['cancellation']['actor_counts']['system']);
        self::assertSame(1, $data['lifecycle_as_of']['terminal']);
        self::assertSame(1, $data['lifecycle_as_of']['open']);
        self::assertSame(1, $data['coverage']['test_excluded']);
        self::assertSame(1, $data['sla']['unmonitored_placed_orders']['first_party_no_commitment']);
        self::assertFalse($data['sla']['available']);
    }

    public function test_real_event_date_cohort_stays_separate_and_later_facts_cannot_change_the_earlier_cutoff(): void
    {
        [$tenant, $buyer, $start] = $this->setupSource();
        $order = $this->createOrder($tenant, $buyer);
        $this->travelTo($start->addDays(40));
        app(OrderServiceInterface::class)->updateStatus($order, OrderStatus::CANCELLED, $buyer);
        $early = $this->report($tenant->id, null, $start, $start->addDays(2)->startOfDay());
        self::assertSame(1, $early['population']['orders']);
        self::assertSame(0, $early['cancellation']['cancelled_orders']);
        self::assertSame('0.00', $early['cancellation']['observed_share_pct']);
        self::assertSame(1, $early['lifecycle_as_of']['open']);
        $late = $this->report($tenant->id, null, $start, $start->addDays(42)->startOfDay());
        self::assertSame('100.00', $late['cancellation']['observed_share_pct']);
        $events = $this->report($tenant->id, null, $start->addDays(40), $start->addDays(42)->startOfDay());
        self::assertSame(0, $events['population']['orders']);
        self::assertSame(1, $events['cancellation_event_counts']['count']);
        self::assertSame(1, $events['cancellation_event_counts']['actor_counts']['customer']);
        self::assertNull($events['cancellation']['observed_share_pct']);
    }

    public function test_real_frozen_vendor_scope_survives_editable_owner_changes_and_global_identity_origin(): void
    {
        [$tenant, $buyer, $start] = $this->setupSource();
        $seller = Vendor::factory()->create();
        $otherSeller = Vendor::factory()->create();
        $this->createOrder($tenant, $buyer);
        $this->createOrder($tenant, $buyer, $otherSeller->id);
        $own = $this->createOrder($tenant, $buyer, $seller->id);
        $this->travelTo($start->addHour());
        app(OrderServiceInterface::class)->updateStatus($own, OrderStatus::CANCELLED, $buyer);
        DB::table('orders')->where('id', $own->id)->update(['vendor_id' => $otherSeller->id]);
        $data = $this->report($tenant->id, $seller->id, $start, $start->addDays(2)->startOfDay());
        self::assertSame(1, $data['population']['orders']);
        self::assertSame(1, $data['population']['vendor_orders']);
        self::assertNull($data['population']['first_party_orders']);
        self::assertSame('100.00', $data['cancellation']['observed_share_pct']);
        self::assertSame(1, $data['cancellation']['actor_counts']['customer']);
        self::assertNull($buyer->fresh()->tenant_id);
    }

    public function test_actual_policy_confirmation_sealed_parcels_and_whole_dispatch_publish_the_seven_section_snapshot(): void
    {
        [$tenant, $buyer, $start] = $this->setupSource();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $operator = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $seller = Vendor::factory()->create(['is_active' => 1]);
        $vendorRole = VendorRole::create(['vendor_id' => $seller->id, 'permission_type' => 1]);
        $vendorAdmin = VendorAdmin::factory()->create(['vendor_id' => $seller->id, 'role_id' => $vendorRole->id]);
        DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $seller->id, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $context = app(TenantContextInterface::class);
        $context->end();
        $context->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->actingAs($operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $operations = app(OperationsServiceInterface::class);
        $staff = new OperationsContext(OperationsActorType::TENANT, (int) $operator->id, (int) $tenant->id);
        $vendor = new OperationsContext(OperationsActorType::VENDOR, (int) $vendorAdmin->id, (int) $tenant->id, (int) $seller->id);
        $policy = $operations->publishPolicy($staff, ['idempotency_key' => (string) Str::uuid(),
            'en' => ['title' => 'Synthetic recorded dispatch policy', 'body' => 'A source integration test, not a real commercial promise.'],
            'ar' => ['title' => 'سياسة إرسال تجريبية', 'body' => 'اختبار تكامل للمصدر وليس تعهداً تجارياً حقيقياً.'],
            'dispatch_hours' => 24, 'required_document_types' => [], 'required_expiry_types' => []]);
        $operations->acceptPolicy($vendor, (int) $policy->id, $policy->policy_hash);
        $this->travelTo($start->addMinutes(30));
        $order = $this->createOrder($tenant, $buyer, (int) $seller->id);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $seller->id, 'type' => ProductType::SIMPLE]);
        $variant = $product->variants()->sole();
        $variant->update(['price' => '50.00', 'is_active' => 1]);
        $balance = app(InventoryServiceInterface::class)->initBalance($variant);
        $balance->update(['on_hand' => 5]);
        $item = OrderItem::factory()->create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'vendor_id' => $seller->id,
            'product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => '50.00', 'unit_discount' => '0.00', 'tax_amount' => '0.00', 'line_total' => '100.00']);
        // Actual pending COD authorizes dispatch without inventing payment/cash collection.
        Payment::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'currency_id' => $order->currency_id,
            'provider' => PaymentGatewayProvider::COD, 'amount' => '100.00', 'status' => PaymentStatus::AWAITING_CONFIRMATION,
            'metadata' => ['synthetic_integration' => true, 'real_cash_collected' => false]]);
        $this->travelTo($start->addHour());
        app(OrderServiceInterface::class)->updateStatus($order, OrderStatus::CONFIRMED, $operator);
        app(ServiceTargetProjectorInterface::class)->project((int) $tenant->id, (int) $order->id);
        $first = Shipment::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'vendor_id' => $seller->id, 'status' => 1]);
        $second = Shipment::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'vendor_id' => $seller->id, 'status' => 1]);
        $this->travelTo($start->addHours(2));
        $packing = app(PackingManifestServiceInterface::class);
        $command = static function () use ($packing, $order): array {
            $state = $packing->state((int) $order->id);

            return ['idempotency_key' => (string) Str::uuid(), 'expected_revision' => $state['revision'],
                'content_fingerprint' => $state['content_fingerprint'], 'message' => 'Synthetic inspected original parcel quantities for source integration.'];
        };
        $packing->save((int) $order->id, $command() + ['allocations' => [
            ['shipment_id' => $first->id, 'order_item_id' => $item->id, 'quantity' => 1],
            ['shipment_id' => $second->id, 'order_item_id' => $item->id, 'quantity' => 1]]]);
        $packing->seal((int) $order->id, $command());
        foreach ([$first, $second] as $index => $parcel) {
            $this->travelTo($start->addMinutes(150 + 30 * $index));
            app(CarrierObservationInterface::class)->recordCarrier(new VerifiedCarrierObservation(
                tenantId: (int) $tenant->id, shipmentId: (int) $parcel->id, providerId: 901, receiptId: 902 + $index,
                eventKey: hash('sha256', 'operations-source-dispatch-'.$parcel->id), payloadHash: hash('sha256', 'synthetic-verified-dispatch-'.$parcel->id),
                status: ShipmentStatus::DISPATCHED, occurredAt: CarbonImmutable::now('UTC'), isTest: false));
        }
        // Explicit test-local projection only; the shipped default-OFF flag is restored immediately.
        $oldFlag = config('shipping.auto_fulfillment_enabled', false);
        $oldTenants = config('shipping.auto_fulfillment_tenant_ids', []);
        try {
            config(['shipping.auto_fulfillment_enabled' => true, 'shipping.auto_fulfillment_tenant_ids' => [(int) $tenant->id]]);
            $projection = app(FulfillmentProjectionInterface::class);
            $projection->request((int) $tenant->id, (int) $order->id);
            $projection->project((int) $tenant->id, (int) $order->id);
        } finally {
            config(['shipping.auto_fulfillment_enabled' => $oldFlag, 'shipping.auto_fulfillment_tenant_ids' => $oldTenants]);
        }
        $projectionState = FulfillmentProjectionRequest::where('order_id', $order->id)->first();
        self::assertSame(OrderStatus::SHIPPED, $order->fresh()->status, json_encode(['blockers' => $projectionState?->blockers, 'error' => $projectionState?->last_error_class], JSON_THROW_ON_ERROR));
        self::assertSame(2, DB::table('order_fulfillment_receipts')->where('order_id', $order->id)->count());
        self::assertSame(3, $balance->fresh()->on_hand);
        $this->travelTo($start->addDays(3)->startOfDay()->addHour());
        $period = ['from' => $start->toDateString(), 'to' => $start->addDay()->toDateString()];
        $base = '/api/tenant/v1/reports/order-operations';
        $id = $this->postJson($base.'/generate', $period)->assertStatus(202)->json('data.generation_id');
        $work = OrderOperationsGeneration::where('public_id', $id)->firstOrFail();
        app(OrderOperationsReportServiceInterface::class)->process((int) $work->id);
        $response = $this->getJson($base.'?'.http_build_query($period))->assertOk()->assertJsonPath('data.available', true);
        $data = $response->json('data.data');
        self::assertSame(['population', 'cancellation', 'cancellation_event_counts', 'lifecycle_as_of', 'dispatch', 'sla', 'coverage'], array_keys($data));
        self::assertSame(1, $data['population']['orders']);
        self::assertSame('0.00', $data['cancellation']['observed_share_pct']);
        self::assertSame(1, $data['dispatch']['whole_order_dispatched']);
        self::assertSame(1, $data['dispatch']['exact_time']);
        self::assertSame(9000, $data['dispatch']['latency']['placement_to_dispatch']['p50_seconds']);
        self::assertSame(7200, $data['dispatch']['latency']['confirmation_to_dispatch']['p50_seconds']);
        self::assertSame(1, $data['sla']['due_commitments']);
        self::assertSame(1, $data['sla']['on_time']);
        self::assertSame('100.00', $data['sla']['on_time_share_pct']);
        self::assertSame(0, $data['coverage']['test_excluded']);
        self::assertStringNotContainsString('payload_hash', $response->getContent());
        self::assertStringNotContainsString('SYNTHETIC BUYER', $response->getContent());
    }
}
