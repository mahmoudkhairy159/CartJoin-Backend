<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Cart\App\Models\Cart;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Reports\App\Contracts\ShoppingFunnelReportServiceInterface;
use Modules\Reports\App\Jobs\GenerateShoppingFunnel;
use Modules\Reports\App\Services\Generators\ShoppingFunnelGenerator;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/** Real Storefront recording/read contracts, Invoice issuance and retained Payment funding; no reporting-source mocks. */
final class ShoppingFunnelRetainedFactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_retained_receipts_produce_a_scoped_queued_report_without_customer_identity(): void
    {
        $fixture = $this->fixture();
        $this->fund($fixture);
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        Queue::fake([GenerateShoppingFunnel::class]);
        $role = TenantRole::create(['tenant_id' => $fixture['tenant']->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $fixture['tenant']->id, 'role_id' => $role->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $fixture['tenant']->id);
        $base = '/api/tenant/v1/reports/shopping-funnel';
        $this->postJson($base.'/generate', ['from' => '2026-11-10', 'to' => '2026-11-10'])->assertStatus(202);
        Queue::pushed(GenerateShoppingFunnel::class)->first()->handle(app(ShoppingFunnelReportServiceInterface::class));
        $response = $this->getJson($base.'?from=2026-11-10&to=2026-11-10')->assertOk()->assertJsonPath('data.available', true);
        self::assertSame([1, 1, 1, 1, 1], array_column($response->json('data.data.stages'), 'journeys'));
        self::assertSame('100.00', $response->json('data.data.stages.4.rate_from_view'));
        self::assertStringNotContainsString($fixture['buyer']->email, $response->getContent());
        self::assertStringNotContainsString($fixture['request']->header('X-Shopping-Journey'), $response->getContent());
    }

    public function test_withdrawal_before_real_funding_keeps_placed_stage_without_inferred_paid_conversion(): void
    {
        $fixture = $this->fixture();
        $this->travel(1)->minutes();
        app(ShoppingMeasurementServiceInterface::class)->withdraw((int) $fixture['tenant']->id, $fixture['request']);
        $this->travel(1)->minutes();
        $this->fund($fixture);
        $data = $this->report($fixture);
        self::assertSame([1, 1, 1, 1, 0], array_column($data['stages'], 'journeys'));
        self::assertSame('collection_ended_early', $data['coverage']['reason']);
        self::assertSame(1, $data['coverage']['collection_ended_early_journeys']);
        self::assertNull($data['stages'][4]['rate_from_view']);
    }

    public function test_canonical_test_capture_is_excluded_even_when_journey_marker_was_false(): void
    {
        $fixture = $this->fixture();
        $this->fund($fixture, true);
        $data = $this->report($fixture);
        self::assertSame(1, $data['coverage']['test_excluded_journeys']);
        self::assertSame(0, $data['population']['admitted']);
        self::assertSame([0, 0, 0, 0, 0], array_column($data['stages'], 'raw_journeys'));
    }

    public function test_vendor_only_counts_its_frozen_chain_and_its_settled_child(): void
    {
        $fixture = $this->fixture(true);
        $fixture['orders'][1]->update(['status' => OrderStatus::CANCELLED]);
        $this->fund($fixture);
        $first = $this->report($fixture, (int) $fixture['vendors'][0]->id);
        $second = $this->report($fixture, (int) $fixture['vendors'][1]->id);
        self::assertSame([1, 1, 1, 1, 1], array_column($first['stages'], 'journeys'));
        self::assertSame([1, 1, 1, 1, 0], array_column($second['stages'], 'journeys'));
        self::assertSame(1, $second['population']['admitted']);
        self::assertArrayNotHasKey('customers', $second);
        self::assertArrayNotHasKey('acquisition', $second);
    }

    public function test_legacy_named_physical_test_history_excludes_genuine_payment_looking_journey(): void
    {
        $fixture = $this->fixture();
        $this->fund($fixture);
        DB::table('order_status_history')->insert(['tenant_id' => $fixture['tenant']->id, 'order_id' => $fixture['orders'][0]->id,
            'to_status' => 'delivered', 'is_test' => 1, 'occurred_at' => '2026-11-10 10:02:00', 'created_at' => '2026-11-10 10:02:00']);
        $data = $this->report($fixture);
        self::assertSame(1, $data['coverage']['test_excluded_journeys']);
        self::assertSame(0, $data['population']['admitted']);
    }

    public function test_physical_test_proof_recorded_after_collection_end_cannot_reclassify_earlier_window(): void
    {
        $fixture = $this->fixture();
        $this->fund($fixture);
        DB::table('order_status_history')->insert(['tenant_id' => $fixture['tenant']->id, 'order_id' => $fixture['orders'][0]->id,
            'to_status' => 'delivered', 'is_test' => 1, 'occurred_at' => '2026-11-10 10:02:00', 'created_at' => '2026-11-12 10:02:00']);
        $data = $this->report($fixture);
        self::assertSame(0, $data['coverage']['test_excluded_journeys']);
        self::assertSame(1, $data['stages'][4]['journeys']);
    }

    private function fixture(bool $split = false): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-01T00:00:00Z'));
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::STOREFRONT_PUBLIC, Origin::UNIT_OF_WORK);
        $measurement = app(ShoppingMeasurementServiceInterface::class);
        $policy = $measurement->updatePolicy((int) $tenant->id, true, 1);
        $currency = Currency::firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'EGP', 'exchange_rate' => '1.00', 'is_active' => 1]);
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($buyer, 'user-api');
        $this->travelTo(CarbonImmutable::parse('2026-11-10T10:00:00Z'));
        $request = Request::create('/api/user/v1/storefront/measurement/journeys', 'POST');
        $admission = $measurement->admit((int) $tenant->id, $policy['notice_version'], $request);
        $request->headers->set('X-Shopping-Journey', $admission['token']);
        $context = app(ShoppingMeasurementRequestContextInterface::class)->forRequest($request);
        self::assertNotNull($context);
        $cart = Cart::create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'currency_id' => $currency->id]);
        $recorder = app(ShoppingFunnelRecorderInterface::class);
        $vendors = $split ? [Vendor::factory()->create(), Vendor::factory()->create()] : [null];
        $orders = [];
        foreach ($vendors as $vendor) {
            if ($vendor !== null) {
                DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
            }
            $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor?->id, 'status' => ProductStatus::ACTIVE, 'published_at' => now()->subMinute()]);
            $variant = ProductVariant::factory()->create(['tenant_id' => $tenant->id, 'product_id' => $product->id]);
            self::assertTrue($recorder->productViewed($context, (int) $product->id, (string) Str::uuid())['recorded']);
            $cart->items()->create(['tenant_id' => $tenant->id, 'variant_id' => $variant->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => '100.00']);
            $recorder->cartQuantityAdded($context, (int) $cart->id, (int) $variant->id, 0, 1, $vendor?->id, (string) Str::uuid());
            $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'vendor_id' => $vendor?->id,
                'currency_id' => $currency->id, 'subtotal' => '100.00', 'grand_total' => '100.00', 'tax_total' => '0.00', 'shipping_total' => '0.00']);
            OrderItem::factory()->create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'vendor_id' => $vendor?->id,
                'product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '100.00', 'tax_amount' => '0.00', 'line_total' => '100.00']);
            $orders[] = $order;
        }
        $submission = $recorder->checkoutSubmitted($context, (int) $cart->id, (string) Str::uuid(), array_map(fn ($vendor) => $vendor?->id, $vendors));
        self::assertNotNull($submission);
        $invoice = app(InvoiceServiceInterface::class)->issueForOrders($orders, (int) $buyer->id, 'funnel-retained-issuance');
        $recorder->invoicePlaced($context, $submission, (int) $invoice->id, array_map(fn ($order) => ['order_id' => $order->id, 'vendor_id' => $order->vendor_id], $orders));

        return compact('tenant', 'buyer', 'request', 'invoice', 'orders', 'vendors');
    }

    private function fund(array $fixture, bool $test = false): void
    {
        $this->travel(1)->minutes();
        Payment::factory()->paid()->create(['tenant_id' => $fixture['tenant']->id, 'invoice_id' => $fixture['invoice']->id,
            'order_id' => null, 'currency_id' => $fixture['invoice']->currency_id, 'amount' => '100.00',
            'metadata' => ['is_test' => $test], 'provider_transaction_id' => $test ? 'CJTEST-FUNNEL' : 'funnel-retained-payment']);
        $fixture['orders'][0]->refresh()->forceFill(['payment_status' => OrderPaymentStatus::PAID,
            'settlement_completed_at' => now(), 'settlement_review_at' => null])->save();
    }

    private function report(array $fixture, ?int $vendor = null): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));

        return app(ShoppingFunnelGenerator::class)->generateAt((int) $fixture['tenant']->id, $vendor, '2026-11-10', '2026-11-10', '2026-11-19 00:00:00');
    }
}
