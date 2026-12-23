<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Contracts\OrderFulfillmentInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;
use Modules\Reports\App\Jobs\ExportMerchantLifecycle;
use Modules\Reports\App\Jobs\GenerateMerchantLifecycle;
use Modules\Reports\App\Services\Generators\MerchantLifecycleGenerator;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind;
use Modules\SettlementPayout\App\Jobs\ReconcileMerchantStatement;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

/** Actual seven-source generator: no aggregate or source-port doubles. */
final class MerchantLifecycleSourceIntegrationTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures, RefreshDatabase;

    private TenantAdmin $owner;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock('2026-11-10T09:00:00.100001Z');
        // Explicit fixture rollout, not backfilled production business evidence.
        foreach (['tenant_merchant_source_state', 'vendor_merchant_source_state', 'merchant_application_source_state', 'merchant_billing_lifecycle_state',
            'merchant_offer_rollout', 'merchant_funding_rollout', 'merchant_commerce_rollout', 'merchant_statement_rollout',
            'order_operations_rollout', 'order_operations_payment_rollout'] as $table) {
            DB::table($table)->update(['recorded_at' => '2026-11-01 00:00:00.000000']);
        }
        $this->tenant = Tenant::factory()->create(['is_active' => 1]);
        $this->tenantId = (int) $this->tenant->id;
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        TenantSetting::query()->where('tenant_id', $this->tenant->id)->firstOrFail()->update(['vendor_marketplace_enabled' => 1]);
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $this->owner = TenantAdmin::factory()->owner()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->vendor = Vendor::factory()->create();
        VendorAdmin::factory()->forVendor($this->vendor->id)->owner()->create();
        $links = app(TenantVendorServiceInterface::class);
        $link = $links->createOne(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id]);
        $links->approve($link->id);
        $this->clock('2026-11-10T10:00:00.200002Z');
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->owner->email, 'password' => 'Sup3rSecret!1',
        ])->assertOk();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        foreach ([null, $this->vendor->id] as $vendorId) {
            $product = Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $vendorId,
                'status' => ProductStatus::ACTIVE, 'published_at' => now()]);
            $product->variants()->firstOrFail()->update(['price' => '25.00']);
        }
        app(TenantContextInterface::class)->end();
        app(MerchantOnboardingServiceInterface::class)->submit(['business_name' => 'PRIVATE application', 'owner_name' => 'PRIVATE applicant',
            'phone' => '+201012345678', 'email' => 'private-application@example.test', 'requested_mode' => 1,
            'idempotency_key' => 'actual-source-report-submission']);
        $this->clock('2026-11-19T10:00:00.000000Z');
        Queue::fake([GenerateMerchantLifecycle::class, ExportMerchantLifecycle::class,
            ReconcileMerchantStatement::class]);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clock(string $value): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($value));
        Carbon::setTestNow(CarbonImmutable::parse($value));
    }

    public function test_actual_sources_keep_global_application_separate_from_business_and_workspace_activation(): void
    {
        $out = app(MerchantLifecycleGenerator::class)->generateAt(null, null, '2026-11-01', '2026-11-30', '2026-11-19 00:00:00');
        self::assertSame(1, $out['applications']['submitted']);
        self::assertSame(0, $out['applications']['provisioned']);
        self::assertSame(1, $out['businesses']['count']);
        self::assertSame(1, $out['workspaces']['count']);
        self::assertSame(1, $out['activation']['businesses']['milestones']['owner_access']['observed']);
        self::assertSame(1, $out['activation']['businesses']['milestones']['eligible_offer']['observed']);
        self::assertSame(1, $out['activation']['workspaces']['milestones']['eligible_offer']['observed']);
        self::assertSame(0, $out['activation']['businesses']['milestones']['funded_purchase']['observed']);
        $json = json_encode($out, JSON_THROW_ON_ERROR);
        foreach ([$this->owner->email, 'PRIVATE applicant', 'private-application@example.test', '+201012345678'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
        $before = app(MerchantLifecycleGenerator::class)->generateAt(null, null, '2026-11-01', '2026-11-30', '2026-11-10 09:00:00.100001');
        self::assertSame(0, $before['businesses']['count']);
        self::assertSame(0, $before['workspaces']['count']);
        $this->actingAs($this->owner, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $base = '/api/tenant/v1/reports/merchant-lifecycle';
        $id = $this->postJson($base.'/generate', ['from_month' => '2026-11', 'to_month' => '2026-11'])
            ->assertStatus(202)->json('data.generation_id');
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle(app(MerchantLifecycleReportServiceInterface::class));
        $this->getJson($base.'/generations/'.$id)->assertJsonPath('data.status', 'ready');
        $this->getJson($base.'?from_month=2026-11&to_month=2026-11')->assertOk()
            ->assertJsonPath('data.data.businesses.count', 1)->assertJsonPath('data.data.workspaces.count', 1)
            ->assertJsonPath('data.data.applications.submitted', 0); // Global unbound application is not this tenant's application.
    }

    public function test_actual_vendor_sources_flow_through_durable_job_and_private_export_without_business_details(): void
    {
        $actor = VendorAdmin::factory()->forVendor($this->vendor->id)->create();
        $this->actingAs($actor, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $base = '/api/vendor/v1/reports/merchant-lifecycle';
        $period = ['from_month' => '2026-11', 'to_month' => '2026-11'];
        $this->postJson($base.'/generate', $period + ['tenant_id' => 999])->assertUnprocessable();
        $id = $this->postJson($base.'/generate', $period)->assertStatus(202)->json('data.generation_id');
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle(app(MerchantLifecycleReportServiceInterface::class));
        $this->getJson($base.'/generations/'.$id)->assertJsonPath('data.status', 'ready');
        $response = $this->getJson($base.'?from_month=2026-11&to_month=2026-11')->assertOk()
            ->assertJsonPath('data.data.workspaces.count', 1)->assertJsonPath('data.data.businesses.applicable', false)
            ->assertJsonPath('data.data.applications.applicable', false)->assertJsonPath('data.data.billing_recovery.applicable', false);
        self::assertSame(['workspaces', 'offers', 'commerce', 'statements'], array_keys($response->json('data.data.coverage.sources')));
        $export = $this->postJson($base.'/export', $period)->assertStatus(202)->json('data.job_id');
        Queue::pushed(ExportMerchantLifecycle::class)->first()->handle(app(MerchantLifecycleReportServiceInterface::class));
        $this->getJson($base.'/exports/'.$export.'/download')->assertOk();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $link = DB::table('tenant_vendors')->where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendor->id)->first();
        app(TenantVendorServiceInterface::class)->suspend((int) $link->id);
        app(TenantContextInterface::class)->end();
        $this->getJson($base.'/exports/'.$export.'/download')->assertNotFound();
    }

    public function test_trusted_test_workspace_is_excluded_without_relabeling_the_live_tenant(): void
    {
        $this->clock('2026-11-12T10:00:00.123456Z');
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        config(['vendor.merchant_lifecycle_source_is_test' => true]);
        $testVendor = Vendor::factory()->create();
        VendorAdmin::factory()->forVendor($testVendor->id)->owner()->create();
        $links = app(TenantVendorServiceInterface::class);
        $testLink = $links->createOne(['tenant_id' => $this->tenant->id, 'vendor_id' => $testVendor->id]);
        $links->approve($testLink->id);
        config(['vendor.merchant_lifecycle_source_is_test' => false]);
        app(TenantContextInterface::class)->end();
        $out = app(MerchantLifecycleGenerator::class)->generateAt($this->tenantId, null, '2026-11-01', '2026-11-30', '2026-11-19 00:00:00');
        self::assertSame(1, $out['businesses']['count']);
        self::assertSame(1, $out['workspaces']['count']);
        self::assertSame(1, $out['coverage']['test_excluded']);
        $own = app(MerchantLifecycleGenerator::class)->generateAt($this->tenantId, (int) $this->vendor->id, '2026-11-01', '2026-11-30', '2026-11-19 00:00:00');
        self::assertSame(1, $own['workspaces']['count']);
        self::assertSame(0, $own['coverage']['test_excluded']);
    }

    public function test_actual_central_customer_checkout_capture_stock_and_physical_receipts_activate_both_populations(): void
    {
        $this->clock('2026-11-11T09:00:00.100001Z');
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
        TenantSetting::query()->where('tenant_id', $this->tenantId)->firstOrFail()->update(['payout_hold_days' => 0]);
        $origin = Tenant::factory()->create();
        $this->user = User::factory()->create(['tenant_id' => $origin->id]);
        $this->userId = (int) $this->user->id;
        PaymentGateway::factory()->cod()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        // Shipping cost is irrelevant to these seven source ports; inventory is real.
        $this->mock(ShippingEstimatorInterface::class)->shouldReceive('estimate')->andReturn([['id' => 1, 'cost' => '0.00']]);
        $cart = $this->createCart();
        foreach ([null, $this->vendor->id] as $vendorId) {
            $variant = $this->createActiveVariant($vendorId);
            $variant->update(['price' => '25.00']);
            app(InventoryServiceInterface::class)->initBalance($variant, tenantId: $this->tenantId)->update(['on_hand' => 10]);
            $this->addCartItem($cart, $variant, 1, '25.00');
        }
        $data = $this->validCheckoutData() + $this->quotedFields($cart);
        $data['shipping_address']['phone'] = '+201001234567';
        $data['billing_address']['phone'] = '+201001234567';
        $response = $this->actingAs($this->user, 'user-api')->postJson('/api/user/v1/checkout', $data,
            ['X-Tenant-ID' => $this->tenantId, 'Idempotency-Key' => 'actual-seven-source-checkout'])->assertCreated();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $invoice = Invoice::query()->with('orders.items')->findOrFail($response->json('data.invoice.id'));
        $this->clock('2026-11-11T10:00:00.200002Z');
        $payment = Payment::query()->where('invoice_id', $invoice->id)->firstOrFail();
        app(PaymentServiceInterface::class)->approveManualCapture((int) $payment->id, TenantAdmin::class, (int) $this->owner->id);
        foreach ($invoice->orders as $order) {
            app(OrderServiceInterface::class)->confirmOrder($order->fresh());
        }
        foreach ($invoice->orders as $order) {
            $items = $order->items->map(fn ($item) => ['id' => (int) $item->id, 'vendor_id' => $item->vendor_id === null ? null : (int) $item->vendor_id,
                'quantity' => (int) $item->quantity, 'refunded_quantity' => 0, 'required_quantity' => (int) $item->quantity])->all();
            foreach ([OrderStatusCode::PROCESSING, OrderStatusCode::SHIPPED, OrderStatusCode::DELIVERED] as $index => $status) {
                $this->clock('2026-11-11T'.(11 + $index).':00:00.300003Z');
                $proof = new PhysicalFulfillmentData($this->tenantId, (int) $order->id, $order->vendor_id === null ? null : (int) $order->vendor_id,
                    $status, 100 + (int) $order->id, 1, str_repeat('a', 64), false, CarbonImmutable::now()->subMinute(), $items);
                self::assertNotNull(DB::transaction(fn () => app(OrderFulfillmentInterface::class)->apply($proof)));
            }
        }
        self::assertSame($origin->id, $this->user->fresh()->tenant_id);
        self::assertDatabaseCount('merchant_funding_receipts', 2);
        app(TenantContextInterface::class)->end();
        $out = app(MerchantLifecycleGenerator::class)->generateAt($this->tenantId, null, '2026-11-01', '2026-11-30', '2026-11-19 00:00:00');
        foreach (['funded_purchase', 'complete_dispatch', 'complete_delivery'] as $milestone) {
            self::assertSame(1, $out['activation']['businesses']['milestones'][$milestone]['observed'], $milestone.' '.json_encode($out['activation']['businesses']));
            self::assertSame(1, $out['activation']['workspaces']['milestones'][$milestone]['observed']);
        }
        self::assertSame(2, DB::table('inventory_reservations')->where('status', 3)->count());
        $this->clock('2026-11-12T10:00:00.400004Z');
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $reviewer = TenantAdmin::factory()->create(['tenant_id' => $this->tenantId, 'role_id' => $this->owner->role_id]);
        $evidence = app(SettlementPaymentEvidenceServiceInterface::class);
        foreach ($invoice->orders->whereNotNull('vendor_id') as $order) {
            // RefreshDatabase defers after-commit listeners; invoke the same
            // public producer explicitly rather than fabricating a snapshot.
            app(CommissionServiceInterface::class)->captureForOrder((int) $order->id);
            app(CommissionAvailabilityInterface::class)->refreshOrder($this->tenantId, (int) $order->id);
            $custody = $evidence->submit($this->tenantId, (int) $this->owner->id, [
                'kind' => SettlementPaymentEvidenceKind::MARKETPLACE_COD->value, 'order_id' => (int) $order->id,
                'payment_id' => (int) $payment->id, 'reference' => 'carrier:deposit-'.$order->id,
                'evidence_sha256' => str_repeat('b', 64), 'amount' => (string) $order->external_payment_due,
                'effective_at' => '2026-11-11T17:00:00Z',
            ]);
            $evidence->review($this->tenantId, (int) $reviewer->id, (int) $custody->id, true, 'Matched carrier remittance and marketplace deposit.');
        }
        $this->clock('2026-11-13T10:00:00.400004Z');
        $generated = app(SettlementGenerationServiceInterface::class)->generate(
            new SettlementGenerationData($this->tenantId, (int) $this->vendor->id, (int) $invoice->currency_id,
                new SettlementPeriod('2026-11-01T00:00:00Z', '2026-11-13T00:00:00Z', 'UTC')));
        self::assertSame('created', $generated->outcome);
        $this->clock('2026-11-13T10:00:01.500005Z');
        self::assertTrue(app(MerchantStatementReconciliationInterface::class)->reconcile($this->tenantId, (int) $generated->settlement->id));
        self::assertDatabaseCount('merchant_statement_reconciliations', 1);
        app(TenantContextInterface::class)->end();
        $afterStatement = app(MerchantLifecycleGenerator::class)->generateAt($this->tenantId, (int) $this->vendor->id, '2026-11-01', '2026-11-30', '2026-11-19 00:00:00');
        self::assertSame(1, $afterStatement['activation']['workspaces']['milestones']['reconciled_statement']['observed']);
        $atRecording = app(MerchantLifecycleGenerator::class)->generateAt($this->tenantId, (int) $this->vendor->id, '2026-11-01', '2026-11-30', '2026-11-13 10:00:01.500005');
        self::assertSame(0, $atRecording['activation']['workspaces']['milestones']['reconciled_statement']['observed']);
    }
}
