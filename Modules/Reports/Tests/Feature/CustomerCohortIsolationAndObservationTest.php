<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Cart\App\Support\GuestPurchaseProof;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Jobs\ExportCustomerCohortSnapshot;
use Modules\Reports\App\Jobs\GenerateCustomerCohortSnapshot;
use Modules\Reports\App\Services\Generators\CustomerCohortGenerator;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Contracts\CohortAcquisitionReadInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

/** Independent API/privacy acceptance; production and producer tests belong to another worker. */
final class CustomerCohortIsolationAndObservationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/tenant/v1/reports/customer-cohorts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:30:00Z'));
    }

    public function test_customer_cohorts_require_staff_authentication_and_report_permission(): void
    {
        $this->getJson(self::BASE.$this->period())->assertUnauthorized();
        $tenant = Tenant::factory()->create();
        $operator = TenantAdmin::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson(self::BASE.$this->period())->assertForbidden();
    }

    public function test_monthly_window_rejects_future_unbounded_and_non_monthly_inputs(): void
    {
        $this->operator(Tenant::factory()->create());
        foreach ([
            '?period=monthly&from=2026-11-01&to=2026-12-31',
            '?period=monthly&from=2025-10-01&to=2026-11-30',
            '?period=monthly&from=2026-09-02&to=2026-11-30',
            '?period=monthly&from=2026-09-01&to=2026-11-29',
            '?period=daily&from=2026-09-01&to=2026-11-30',
        ] as $query) {
            $this->getJson(self::BASE.$query)->assertUnprocessable();
        }
    }

    public function test_reading_an_unbuilt_snapshot_never_scans_customer_or_purchase_facts(): void
    {
        $this->operator(Tenant::factory()->create());
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        $this->getJson(self::BASE.$this->period())->assertOk()->assertJsonPath('data.available', false);
        foreach ($queries as $sql) {
            self::assertDoesNotMatchRegularExpression('/\b(?:from|join)\s+["`]?\b(?:users|orders|order_items|payments|user_tenant_customers)\b/i', $sql, $sql);
        }
    }

    public function test_one_central_customer_has_one_origin_but_independent_store_relationships(): void
    {
        [$origin, $other] = [Tenant::factory()->create(), Tenant::factory()->create()];
        $this->travelTo(CarbonImmutable::parse('2026-09-03T10:00:00Z'));
        $customer = User::factory()->create(['tenant_id' => $origin->id]);
        $this->travelTo(CarbonImmutable::parse('2026-10-04T10:00:00Z'));
        app(TenantContextInterface::class)->central(fn () => TenantCustomer::create([
            'tenant_id' => $other->id, 'user_id' => $customer->id,
        ]));
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:30:00Z'));
        $service = app(CohortAcquisitionReadInterface::class);
        $context = app(TenantContextInterface::class);
        $context->initialize($origin, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $first = $service->counts($origin->id, '2026-09-01', '2026-12-01', '2026-11-19');
        $context->initialize($other, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $second = $service->counts($other->id, '2026-09-01', '2026-12-01', '2026-11-19');
        self::assertSame(1, $first['registrations']);
        self::assertSame(1, $first['relationships']);
        self::assertSame(0, $second['registrations']);
        self::assertSame(1, $second['relationships']);
        self::assertSame($origin->id, $customer->fresh()->tenant_id);
        self::assertSame(1, DB::table('customer_registration_facts')->where('user_id', $customer->id)->count());
    }

    public function test_legacy_registration_is_unknown_and_test_observations_are_not_acquisition(): void
    {
        $tenant = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-09-03T10:00:00Z'));
        // Simulates a pre-observation record: no new observer is run or timestamp invented.
        $legacy = User::withoutEvents(fn () => User::factory()->create(['tenant_id' => $tenant->id]));
        config(['reports.cohort_source_is_test' => true]);
        User::factory()->create(['tenant_id' => $tenant->id]);
        config(['reports.cohort_source_is_test' => false]);
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $data = app(CohortAcquisitionReadInterface::class)->counts($tenant->id, '2026-09-01', '2026-12-01', '2026-11-19');
        self::assertSame(0, $data['registrations']);
        self::assertSame(0, $data['relationships']);
        self::assertSame(1, $data['unknown_registration']);
        self::assertFalse(DB::table('customer_registration_facts')->where('user_id', $legacy->id)->exists());
    }

    public function test_central_buyer_has_store_local_first_purchase_months_and_no_cross_store_activity(): void
    {
        [$first, $second] = [Tenant::factory()->create(), Tenant::factory()->create()];
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $first->id]);
        $this->purchase($first, $buyer, '2026-09-10T10:00:00Z');
        $this->purchase($first, $buyer, '2026-10-10T10:00:00Z');
        $this->purchase($second, $buyer, '2026-10-11T10:00:00Z');
        $firstData = $this->cohorts($first);
        $secondData = $this->cohorts($second);
        self::assertSame(1, $firstData['cohorts'][0]['buyers']);
        self::assertSame(1, $firstData['cohorts'][0]['cells'][0]['buyers']);
        self::assertSame('100.00', $firstData['cohorts'][0]['cells'][0]['rate']);
        self::assertSame(0, $secondData['cohorts'][0]['buyers']);
        self::assertSame(1, $secondData['cohorts'][1]['buyers']);
        self::assertSame($first->id, $buyer->fresh()->tenant_id);
    }

    public function test_partial_and_future_utc_months_never_publish_complete_retention_rates(): void
    {
        $tenant = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->purchase($tenant, $buyer, '2026-09-30T23:59:59Z');
        $this->purchase($tenant, $buyer, '2026-10-01T00:00:00Z');
        $this->purchase($tenant, $buyer, '2026-11-18T23:59:59Z');
        // Same-day events lie beyond the retained complete-day observation cutoff.
        $this->purchase($tenant, $buyer, '2026-11-19T00:00:00Z');
        $data = $this->cohorts($tenant);
        $row = $data['cohorts'][0];
        self::assertSame(1, $row['buyers']);
        self::assertSame('complete', $row['cells'][0]['observation']);
        self::assertSame('100.00', $row['cells'][0]['rate']);
        self::assertSame('partial', $row['cells'][1]['observation']);
        self::assertSame(1, $row['cells'][1]['buyers']);
        self::assertNull($row['cells'][1]['rate']);
        self::assertSame('future', $row['cells'][2]['observation']);
        self::assertNull($row['cells'][2]['buyers']);
        self::assertNull($row['cells'][2]['rate']);
        self::assertSame('2026-11-19T00:00:00+00:00', $data['_as_of']);
    }

    public function test_failed_test_attempt_does_not_poison_real_purchase_but_captured_test_does(): void
    {
        $tenant = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $realBuyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $testBuyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $real = $this->purchase($tenant, $realBuyer, '2026-09-10T10:00:00Z');
        Payment::factory()->failed()->create([
            'tenant_id' => $tenant->id, 'order_id' => $real->id, 'invoice_id' => null,
            'currency_id' => 1, 'amount' => '100.00', 'metadata' => ['is_test' => true],
            'provider_transaction_id' => 'CJTEST-FAILED-ONLY',
        ]);
        $this->purchase($tenant, $testBuyer, '2026-09-11T10:00:00Z', true);
        $data = $this->cohorts($tenant);
        self::assertSame(1, $data['cohorts'][0]['buyers']);
        self::assertSame(1, $data['coverage']['test_excluded']);
    }

    public function test_real_guest_claim_does_not_rewrite_an_earlier_observation_cutoff(): void
    {
        $tenant = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-11-15T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id, 'phone' => '201012345678']);
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])
            ->assertCreated()->json('data.token');
        $session = GuestShoppingSession::firstOrFail();
        $session->user->update(['guest_phone' => '01012345678']);
        $order = $this->purchase($tenant, $session->user, '2026-11-15T11:00:00Z', guestInvoice: true);
        $order->addresses()->create(['tenant_id' => $tenant->id, 'type' => \Modules\Order\App\Enums\OrderAddressTypeCode::SHIPPING->value,
            'phone' => '01012345678', 'first_name' => 'Guest', 'last_name' => 'Buyer', 'address_line_1' => 'Test street']);
        $before = $this->cohorts($tenant);
        self::assertSame(1, $before['coverage']['guest_purchase_groups']);
        self::assertSame(0, $before['cohorts'][2]['buyers']);
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $proof = app(OtpServiceInterface::class)->issueOtp((int) $session->user_id,
            OtpPurpose::GuestPurchaseClaim->value, GuestPurchaseProof::otpTarget((int) $tenant->id, (int) $order->invoice_id, '201012345678'));
        $this->postJson('/api/user/v1/guest/claim', ['code' => $proof->code], [
            'X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $token,
        ])->assertOk();
        self::assertSame($buyer->id, $order->fresh()->user_id);
        self::assertSame($session->user_id, (int) DB::table('cohort_order_identities')->where('order_id', $order->id)->value('user_id'));
        $stillBefore = $this->cohorts($tenant);
        self::assertSame($before['cohorts'], $stillBefore['cohorts']);
        $this->travelTo(CarbonImmutable::parse('2026-11-20T10:00:00Z'));
        $after = app(CustomerCohortGenerator::class)->generate($tenant->id, null, '2026-09-01', '2026-11-30');
        self::assertSame(0, $after['coverage']['guest_purchase_groups']);
        self::assertSame(1, $after['cohorts'][2]['buyers']);
    }

    public function test_generation_is_queued_id_only_and_foreign_store_cannot_inspect_its_work(): void
    {
        $tenant = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->purchase($tenant, $buyer, '2026-09-10T10:00:00Z');
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:30:00Z'));
        $this->operator($tenant);
        Queue::fake([GenerateCustomerCohortSnapshot::class]);
        $queued = $this->postJson(self::BASE.'/generate', [
            'period' => 'monthly', 'from' => '2026-09-01', 'to' => '2026-11-30',
        ])->assertStatus(202)->assertJsonPath('data.status', 'queued');
        $id = $queued->json('data.generation_id');
        Queue::assertPushed(GenerateCustomerCohortSnapshot::class, 1);
        $this->getJson(self::BASE.$this->period())->assertOk()->assertJsonPath('data.available', false);
        $job = Queue::pushed(GenerateCustomerCohortSnapshot::class)->first();
        self::assertIsInt($job->generationId);
        self::assertStringNotContainsString($buyer->email, serialize($job));
        self::assertStringNotContainsString($buyer->phone, serialize($job));
        $job->handle(app(CohortReportServiceInterface::class));
        $this->getJson(self::BASE.'/generations/'.$id)->assertOk()->assertJsonPath('data.status', 'ready');
        $ready = $this->getJson(self::BASE.$this->period())->assertOk()->assertJsonPath('data.data.cohorts.0.buyers', 1);
        self::assertStringNotContainsString($buyer->email, $ready->getContent());
        self::assertStringNotContainsString($buyer->phone, $ready->getContent());
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($other, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->operator($other);
        $this->getJson(self::BASE.'/generations/'.$id)->assertNotFound();
        $this->getJson(self::BASE.$this->period())->assertOk()->assertJsonPath('data.available', false);
    }

    public function test_vendor_snapshot_uses_frozen_seller_and_revocation_blocks_ready_export(): void
    {
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        [$original, $replacement] = [Vendor::factory()->create(), Vendor::factory()->create()];
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $order = $this->purchase($tenant, $buyer, '2026-09-10T10:00:00Z');
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $original->id]);
        $variant = ProductVariant::factory()->create(['tenant_id' => $tenant->id, 'product_id' => $product->id]);
        $item = OrderItem::factory()->create([
            'tenant_id' => $tenant->id, 'order_id' => $order->id, 'vendor_id' => $original->id,
            'product_id' => $product->id, 'variant_id' => $variant->id,
            'unit_price' => '100.00', 'tax_amount' => '0.00', 'quantity' => 1, 'line_total' => '100.00',
        ]);
        // Later mutable catalog/legacy row ownership cannot rewrite the retained placement owner.
        $product->update(['vendor_id' => $replacement->id]);
        $item->update(['vendor_id' => $replacement->id]);
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:30:00Z'));
        $originalData = $this->cohorts($tenant, $original->id);
        $replacementData = $this->cohorts($tenant, $replacement->id);
        self::assertSame(1, $originalData['cohorts'][0]['buyers']);
        self::assertSame(0, $replacementData['cohorts'][0]['buyers']);
        self::assertFalse($originalData['acquisition']['registrations']['available']);
        self::assertNull($originalData['acquisition']['registrations']['count']);
        foreach ([$original, $replacement] as $vendor) {
            DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id,
                'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        }
        $operator = VendorAdmin::factory()->forVendor($original->id)->create();
        $this->actingAs($operator, 'vendor-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        Queue::fake([GenerateCustomerCohortSnapshot::class, ExportCustomerCohortSnapshot::class]);
        $base = '/api/vendor/v1/reports/customer-cohorts';
        $period = ['period' => 'monthly', 'from' => '2026-09-01', 'to' => '2026-11-30'];
        $this->postJson($base.'/generate', $period)->assertStatus(202);
        Queue::pushed(GenerateCustomerCohortSnapshot::class)->first()->handle(app(CohortReportServiceInterface::class));
        $this->getJson($base.$this->period())->assertOk()->assertJsonPath('data.data.cohorts.0.buyers', 1);
        $id = $this->postJson($base.'/export', $period)->assertStatus(202)->json('data.job_id');
        $this->getJson('/api/vendor/v1/reports/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'queued');
        Queue::assertPushed(ExportCustomerCohortSnapshot::class, 1);
        Queue::pushed(ExportCustomerCohortSnapshot::class)->first()->handle(app(CohortReportServiceInterface::class));
        $this->getJson('/api/vendor/v1/reports/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->getJson('/api/vendor/v1/reports/exports/'.$id.'/download')->assertOk();
        DB::table('tenant_vendors')->where(['tenant_id' => $tenant->id, 'vendor_id' => $original->id])->update(['status' => 3]);
        $this->getJson('/api/vendor/v1/reports/exports/'.$id)->assertNotFound();
        $this->getJson('/api/vendor/v1/reports/exports/'.$id.'/download')->assertNotFound();
        $this->getJson($base.$this->period())->assertNotFound();
    }

    public function test_legacy_purchase_identity_stays_unknown_instead_of_using_current_owner(): void
    {
        $tenant = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $legacy = $this->purchase($tenant, $buyer, '2026-09-10T10:00:00Z', false, true);
        $data = $this->cohorts($tenant);
        self::assertSame(1, $data['coverage']['unknown_purchase_identity']);
        self::assertSame(0, $data['cohorts'][0]['buyers']);
        self::assertFalse(DB::table('cohort_order_identities')->where('order_id', $legacy->id)->exists());
        self::assertSame($buyer->id, $legacy->fresh()->user_id);
    }

    public function test_paid_invoice_sibling_does_not_give_cancelled_unfunded_seller_a_cohort_buyer(): void
    {
        $tenant = Tenant::factory()->create();
        [$sellerA, $sellerB] = [Vendor::factory()->create(), Vendor::factory()->create()];
        $this->travelTo(CarbonImmutable::parse('2026-09-10T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $orders = [];
        foreach ([$sellerA, $sellerB] as $vendor) {
            $order = Order::factory()->create([
                'tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'vendor_id' => $vendor->id,
                'grand_total' => '100.00', 'subtotal' => '100.00', 'tax_total' => '0.00', 'shipping_total' => '0.00',
            ]);
            $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
            $variant = ProductVariant::factory()->create(['tenant_id' => $tenant->id, 'product_id' => $product->id]);
            OrderItem::factory()->create(['tenant_id' => $tenant->id, 'order_id' => $order->id,
                'vendor_id' => $vendor->id, 'product_id' => $product->id, 'variant_id' => $variant->id,
                'quantity' => 1, 'unit_price' => '100.00', 'tax_amount' => '0.00', 'line_total' => '100.00']);
            $orders[] = $order;
        }
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $invoice = app(InvoiceServiceInterface::class)->issueForOrders($orders, (int) $buyer->id, 'independent-cancelled-seller');
        $orders[1]->refresh()->update(['status' => OrderStatus::CANCELLED]);
        Payment::factory()->paid()->create(['tenant_id' => $tenant->id, 'invoice_id' => $invoice->id,
            'order_id' => null, 'currency_id' => 1, 'amount' => '100.00', 'metadata' => ['is_test' => false]]);
        $orders[0]->refresh()->forceFill(['payment_status' => OrderPaymentStatus::PAID,
            'settlement_completed_at' => now(), 'settlement_review_at' => null])->save();
        $funding = app(CohortFundingReadInterface::class)->forPurchase((int) $tenant->id, (int) $invoice->id, null, now()->addDay());
        self::assertSame('qualified', $funding['state']);
        self::assertSame([$orders[0]->id], $funding['settled_order_ids']);
        self::assertSame(1, $this->cohorts($tenant, $sellerA->id)['cohorts'][0]['buyers']);
        self::assertSame(0, $this->cohorts($tenant, $sellerB->id)['cohorts'][0]['buyers']);
    }

    private function purchase(Tenant $tenant, User $buyer, string $at, bool $test = false, bool $legacyIdentity = false, bool $guestInvoice = false): Order
    {
        $this->travelTo(CarbonImmutable::parse($at));
        $invoiceId = $guestInvoice ? app(TenantContextInterface::class)->central(fn () => \Modules\Invoice\App\Models\Invoice::create([
            'tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'currency_id' => 1,
            'invoice_number' => 'COHORT-GUEST-INVOICE', 'subtotal' => '100.00', 'grand_total' => '100.00',
        ])->id) : null;
        $create = fn () => Order::factory()->create([
            'tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'invoice_id' => $invoiceId,
            'is_guest_checkout' => (int) $guestInvoice,
            'currency_id' => 1, 'grand_total' => '100.00', 'subtotal' => '100.00',
            'tax_total' => '0.00', 'shipping_total' => '0.00',
        ]);
        $order = app(TenantContextInterface::class)->central(fn () => $legacyIdentity ? Order::withoutEvents($create) : $create());
        app(TenantContextInterface::class)->central(function () use ($order, $test): void {
            Payment::factory()->paid()->create([
                'tenant_id' => $order->tenant_id, 'order_id' => $order->invoice_id === null ? $order->id : null, 'invoice_id' => $order->invoice_id,
                'currency_id' => 1, 'amount' => '100.00',
                'provider_transaction_id' => $test ? 'CJTEST-CAPTURE-'.$order->id : 'retained-capture-'.$order->id,
                'metadata' => ['is_test' => $test],
            ]);
            $order->forceFill(['payment_status' => OrderPaymentStatus::PAID,
                'settlement_completed_at' => now(), 'settlement_review_at' => null])->save();
            self::assertSame($test ? 'test' : 'qualified', app(CohortFundingReadInterface::class)
                ->forPurchase((int) $order->tenant_id, $order->invoice_id, $order->invoice_id === null ? (int) $order->id : null, now()->addDay())['state']);
        });

        return $order;
    }

    private function cohorts(Tenant $tenant, ?int $vendorId = null): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:30:00Z'));
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);

        return app(CustomerCohortGenerator::class)->generate($tenant->id, $vendorId, '2026-09-01', '2026-11-30');
    }

    private function operator(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $operator = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);

        return $operator;
    }

    private function period(): string
    {
        return '?period=monthly&from=2026-09-01&to=2026-11-30';
    }
}
