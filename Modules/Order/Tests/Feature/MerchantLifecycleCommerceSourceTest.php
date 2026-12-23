<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceReadInterface;
use Modules\Order\App\Contracts\OrderFulfillmentInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MerchantLifecycleCommerceSourceTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures,RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock('2026-11-19T10:00:00.123456Z');
        $this->setUpCheckoutFixtures();
        $this->bindInventoryDouble();
        $this->user = User::factory()->create(['tenant_id' => null]);
        $this->userId = (int) $this->user->id;
        app(TenantCustomerServiceInterface::class)->ensureRelationship($this->user);
        Bus::fake();
        foreach (['merchant_funding_rollout', 'merchant_commerce_rollout', 'order_operations_rollout', 'order_operations_payment_rollout'] as $table) {
            DB::table($table)->update(['recorded_at' => '2026-11-01 00:00:00.000000']);
        }
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function clock(string $time): void
    {
        Carbon::setTestNow(CarbonImmutable::parse($time));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time));
    }

    private function split(bool $http = false): Invoice
    {
        $vendor = Vendor::factory()->create();
        $a = $this->createActiveVariant((int) $vendor->id);
        $b = $this->createActiveVariant(null);
        $cart = $this->createCart();
        $this->addCartItem($cart, $a, 1, '10.00');
        $this->addCartItem($cart, $b, 1, '30.00');
        if (! $http) {
            return $this->checkoutInvoice('merchant-source-'.uniqid());
        }
        $data = $this->validCheckoutData() + $this->quotedFields($cart);
        $data['shipping_address']['phone'] = '+201001234567';
        $data['billing_address']['phone'] = '+201001234567';
        $response = $this->actingAs($this->user, 'user-api')->postJson('/api/user/v1/checkout', $data, ['X-Tenant-ID' => $this->tenantId, 'Idempotency-Key' => 'merchant-guarded-checkout']);
        $response->assertCreated();
        // Request tenancy teardown must not change the background source's explicit tenant scope.
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);

        return Invoice::query()->findOrFail($response->json('data.invoice.id'));
    }

    private function fund(Invoice $invoice): void
    {
        $p = Payment::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $this->clock('2026-11-19T11:00:00.654321Z');
        app(PaymentServiceInterface::class)->approveManualCapture((int) $p->id, TenantAdmin::class, 1);
        // Actual producer, including tender/inventory settlement, not a test-written paid status.
        foreach ($invoice->orders as $order) {
            app(OrderServiceInterface::class)->confirmOrder($order->fresh());
        }
    }

    private function read(?int $vendorId = null, ?string $cutoff = null, string $inception = '2026-11-02T00:00:00Z'): array
    {
        return app(MerchantLifecycleCommerceReadInterface::class)->forMerchant($this->tenantId, $vendorId, CarbonImmutable::parse($inception), $cutoff === null ? CarbonImmutable::now('UTC')->addSecond() : CarbonImmutable::parse($cutoff));
    }

    private function physical(Order $order, OrderStatusCode $status, ?string $at): OrderFulfillmentReceipt
    {
        $items = $order->items->map(fn ($i) => ['id' => (int) $i->id, 'vendor_id' => $i->vendor_id === null ? null : (int) $i->vendor_id, 'quantity' => (int) $i->quantity, 'refunded_quantity' => (int) $i->refunded_qty, 'required_quantity' => (int) $i->quantity - (int) $i->refunded_qty])->all();
        $proof = new PhysicalFulfillmentData($this->tenantId, (int) $order->id, $order->vendor_id === null ? null : (int) $order->vendor_id, $status, 17, 1, str_repeat('a', 64), false, $at === null ? null : CarbonImmutable::parse($at), $items);
        $receipt = DB::transaction(fn () => app(OrderFulfillmentInterface::class)->apply($proof));
        $this->assertNotNull($receipt);

        return $receipt;
    }

    public function test_guarded_global_buyer_split_checkout_real_capture_and_settlement_uses_original_child_scope(): void
    {
        $invoice = $this->split(true);
        $orders = $invoice->orders;
        $vendor = (int) $orders->firstWhere('vendor_id', '!=', null)->vendor_id;
        $this->assertSame('not_observed', $this->read()['milestones']['funded_purchase']['state']);
        $this->fund($invoice);
        $r = $this->read($vendor);
        $this->assertSame('observed', $r['milestones']['funded_purchase']['state']);
        $this->assertSame('2026-11-19T11:00:00.654321+00:00', $r['milestones']['funded_purchase']['occurred_at']);
        $this->assertTrue($r['milestones']['funded_purchase']['first_proven']);
        $this->assertSame(['2026-11'], $r['activity_months']);
        $this->assertSame('not_observed', $this->read($vendor + 100)['milestones']['funded_purchase']['state']);
        $orders->first()->forceFill(['vendor_id' => null, 'grand_total' => '1.00'])->save();
        $this->assertSame($r, $this->read($vendor));
        $this->assertNull($this->user->fresh()->tenant_id);
    }

    public function test_complete_physical_receipts_are_distinct_from_funding_and_preserve_precise_clocks(): void
    {
        $invoice = $this->split();
        $this->fund($invoice);
        $order = $invoice->orders->first();
        $vendor = $order->vendor_id === null ? null : (int) $order->vendor_id;
        $this->clock('2026-11-19T12:00:00.100001Z');
        $this->physical($order, OrderStatusCode::PROCESSING, '2026-11-19T11:59:00.000003Z');
        $this->clock('2026-11-19T13:00:00.100002Z');
        $this->physical($order->fresh(), OrderStatusCode::SHIPPED, '2026-11-19T12:59:00.000004Z');
        $this->clock('2026-11-19T14:00:00.100003Z');
        $this->physical($order->fresh(), OrderStatusCode::DELIVERED, '2026-11-19T13:59:00.000005Z');
        $r = $this->read($vendor);
        $this->assertSame('2026-11-19T12:59:00.000004+00:00', $r['milestones']['complete_dispatch']['occurred_at']);
        $this->assertSame('2026-11-19T13:59:00.000005+00:00', $r['milestones']['complete_delivery']['occurred_at']);
        $this->assertTrue($r['milestones']['complete_delivery']['first_proven']);
        $old = $this->read($vendor, '2026-11-19T14:00:00.100003Z');
        $this->assertSame('not_observed', $old['milestones']['complete_delivery']['state']);
    }

    public function test_missing_physical_clock_does_not_suppress_funded_month_activity(): void
    {
        $invoice = $this->split();
        $this->fund($invoice);
        $order = $invoice->orders->first();
        $this->clock('2026-11-19T12:00:00.100001Z');
        $this->physical($order, OrderStatusCode::PROCESSING, '2026-11-19T11:59:00Z');
        $this->physical($order->fresh(), OrderStatusCode::SHIPPED, null);
        $r = $this->read();
        $this->assertSame('observed', $r['milestones']['complete_dispatch']['state']);
        $this->assertNull($r['milestones']['complete_dispatch']['occurred_at']);
        $this->assertFalse($r['milestones']['complete_dispatch']['first_proven']);
        $this->assertFalse($r['coverage']['complete']);
        $this->assertTrue($r['coverage']['activity_complete']);
        $this->assertSame(['2026-11'], $r['activity_months']);
    }

    public function test_known_later_legacy_test_receipt_does_not_rewrite_earlier_cutoff(): void
    {
        $invoice = $this->split();
        $this->fund($invoice);
        $order = $invoice->orders->first();
        $vendor = $order->vendor_id === null ? null : (int) $order->vendor_id;
        $before = $this->read($vendor, '2026-11-19T11:30:00Z');
        $this->clock('2026-11-19T12:00:00.100001Z');
        $packing = $this->physical($order, OrderStatusCode::PROCESSING, '2026-11-19T11:59:00Z');
        // A pre-existing test receipt remains readable after the live transition started rejecting test proof.
        $packing->replicate()->forceFill([
            'target_status' => OrderStatusCode::SHIPPED,
            'is_test' => true,
            'occurred_at' => null,
            'precise_occurred_at' => null,
            'event_snapshot' => null,
        ])->save();
        $this->assertSame($before, $this->read($vendor, '2026-11-19T11:30:00Z'));
        $at = $this->read($vendor, '2026-11-19T12:00:00.100001Z');
        $this->assertSame('observed', $at['milestones']['funded_purchase']['state']);
        $later = $this->read($vendor, '2026-11-19T12:00:00.100002Z');
        $this->assertSame(1, $later['coverage']['test_excluded']);
        if ($vendor !== null) {
            $this->assertSame([], $later['activity_months']);
        }
    }

    public function test_pre_rollout_merchant_has_observed_not_proven_first_and_unknown_absence(): void
    {
        $invoice = $this->split();
        $this->fund($invoice);
        $r = $this->read(inception: '2026-10-01T00:00:00Z');
        $this->assertSame('observed', $r['milestones']['funded_purchase']['state']);
        $this->assertFalse($r['milestones']['funded_purchase']['first_proven']);
        $this->assertFalse($r['coverage']['activity_complete']);
        $this->assertSame('unknown', $r['milestones']['complete_delivery']['state']);
    }

    public function test_parent_rollback_removes_funding_and_precise_physical_evidence(): void
    {
        $invoice = $this->split();
        $order = $invoice->orders->first();
        $level = DB::transactionLevel();
        DB::beginTransaction();
        $this->fund($invoice);
        $this->clock('2026-11-19T12:00:00Z');
        $this->physical($order->fresh(), OrderStatusCode::PROCESSING, '2026-11-19T11:59:00Z');
        DB::rollBack($level);
        $this->assertDatabaseCount('merchant_funding_receipts', 0);
        $this->assertDatabaseCount('order_fulfillment_receipts', 0);
    }

    public function test_wrong_resolved_tenant_returns_404_not_other_merchants_activity(): void
    {
        $other = Tenant::factory()->create();
        $this->expectException(HttpException::class);
        app(MerchantLifecycleCommerceReadInterface::class)->forMerchant((int) $other->id, null, CarbonImmutable::now()->subMonth(), CarbonImmutable::now());
    }

    public function test_legacy_second_precision_receipt_is_observed_without_invented_first_latency(): void
    {
        $invoice = $this->split();
        $this->fund($invoice);
        $order = $invoice->orders->first();
        $this->clock('2026-11-19T12:00:00.100001Z');
        $this->physical($order, OrderStatusCode::PROCESSING, '2026-11-19T11:59:00Z');
        $this->physical($order->fresh(), OrderStatusCode::SHIPPED, '2026-11-19T11:59:59.123456Z');
        // Fixture models evidence retained before the additive precision rollout, not a producer rewrite.
        DB::table('order_fulfillment_receipts')->update(['precise_occurred_at' => null, 'precise_recorded_at' => null]);
        $r = $this->read();
        $this->assertSame('observed', $r['milestones']['complete_dispatch']['state']);
        $this->assertNull($r['milestones']['complete_dispatch']['occurred_at']);
        $this->assertFalse($r['milestones']['complete_dispatch']['first_proven']);
        $this->assertTrue($r['coverage']['activity_complete']);
    }

    public function test_incomplete_quantity_proof_cannot_create_a_whole_dispatch_milestone(): void
    {
        $invoice = $this->split();
        $this->fund($invoice);
        $order = $invoice->orders->first();
        $this->clock('2026-11-19T12:00:00.100001Z');
        $this->physical($order, OrderStatusCode::PROCESSING, '2026-11-19T11:59:00Z');
        $item = $order->items->first();
        $proof = new PhysicalFulfillmentData($this->tenantId, (int) $order->id, $order->vendor_id === null ? null : (int) $order->vendor_id, OrderStatusCode::SHIPPED, 17, 1, str_repeat('a', 64), false, null, [['id' => (int) $item->id, 'vendor_id' => $item->vendor_id === null ? null : (int) $item->vendor_id, 'quantity' => 2, 'refunded_quantity' => 0, 'required_quantity' => 2]]);
        try {
            DB::transaction(fn () => app(OrderFulfillmentInterface::class)->apply($proof));
            $this->fail('An unproven whole-order quantity must be rejected.');
        } catch (\DomainException) {
            $this->assertSame('not_observed', $this->read()['milestones']['complete_dispatch']['state']);
        }
    }

    public function test_only_original_invoice_full_qualification_counts_not_sibling_order_payment(): void
    {
        $invoice = $this->split();
        $order = $invoice->orders->first();
        Payment::factory()->create(['tenant_id' => $this->tenantId, 'invoice_id' => null, 'order_id' => $order->id, 'currency_id' => $invoice->currency_id, 'amount' => $order->grand_total, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        app(OrderServiceInterface::class)->confirmOrder($order);
        $this->assertNotSame('observed', $this->read()['milestones']['funded_purchase']['state']);
        $this->assertDatabaseCount('merchant_funding_receipts', 0);
    }

    public function test_precision_migration_down_preserves_orders_and_old_receipts_without_backfill(): void
    {
        $invoice = $this->split();
        $this->fund($invoice);
        $order = $invoice->orders->first();
        $this->clock('2026-11-19T12:00:00Z');
        $this->physical($order, OrderStatusCode::PROCESSING, '2026-11-19T11:59:00Z');
        $orderCount = DB::table('orders')->count();
        $migration = require base_path('Modules/Order/Database/migrations/2026_11_19_100201_retain_precise_merchant_fulfillment_clocks.php');
        $migration->down();
        $this->assertDatabaseCount('orders', $orderCount);
        $this->assertDatabaseCount('order_fulfillment_receipts', 1);
        $migration->up();
        $this->assertNull(DB::table('order_fulfillment_receipts')->value('precise_recorded_at'));
        $this->assertFalse($this->read()['coverage']['complete']);
    }

    public function test_lifetime_scan_passes_two_hundred_orders_without_truncating_latest_funding(): void
    {
        $invoice = $this->split();
        $first = $invoice->orders->first();
        for ($i = 0; $i < 201; $i++) {
            $last = Order::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => null, 'user_id' => $this->userId, 'currency_id' => $invoice->currency_id, 'grand_total' => '100.00']);
        }
        Payment::factory()->create(['tenant_id' => $this->tenantId, 'invoice_id' => null, 'order_id' => $last->id, 'currency_id' => $invoice->currency_id, 'amount' => '100.00', 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        app(OrderServiceInterface::class)->confirmOrder($last);
        $r = $this->read();
        $this->assertSame('observed', $r['milestones']['funded_purchase']['state']);
        $this->assertSame(['2026-11'], $r['activity_months']);
        $this->assertTrue($r['coverage']['activity_complete']);
    }
}
