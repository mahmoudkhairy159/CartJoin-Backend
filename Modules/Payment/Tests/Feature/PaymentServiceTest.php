<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentAttemptRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Exceptions\CurrencyMismatchException;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout: `PaymentServiceInterface::initiate()` now takes
 * an `Invoice`, not an `Order` — `createInvoiceForOrder()` below builds the
 * minimal umbrella invoice each test needs (one order, matching this
 * project's actual checkout output for a single-vendor cart, the N=1 case).
 * `Payment`/`PaymentIntent` rows created by `initiate()` are keyed by
 * `invoice_id`, with `order_id` left null — assertions read `invoice_id`.
 */
class PaymentServiceTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    protected PaymentServiceInterface $paymentService;

    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentService = app(PaymentServiceInterface::class);
        $this->tenant = $this->tenantInContext();
        $this->tenantId = (int) $this->tenant->id;
    }

    public function test_payment_service_is_bound_to_interface(): void
    {
        $this->assertInstanceOf(PaymentServiceInterface::class, $this->paymentService);
    }

    public function test_payment_service_implements_payment_initiator_interface(): void
    {
        $this->assertInstanceOf(
            PaymentInitiatorInterface::class,
            $this->paymentService,
        );
    }

    public function test_payment_initiator_interface_resolves_to_payment_service(): void
    {
        $resolved = app(PaymentInitiatorInterface::class);

        $this->assertInstanceOf(PaymentServiceInterface::class, $resolved);
    }

    public function test_get_active_methods_returns_only_active_gateways_for_tenant(): void
    {
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);
        PaymentGateway::factory()->bankTransfer()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => false,
        ]);

        $methods = $this->paymentService->getActiveMethods($this->tenantId);

        $this->assertCount(1, $methods);
        $this->assertEquals(PaymentGatewayProvider::COD, $methods->first()->provider);
    }

    public function test_get_active_methods_is_tenant_scoped(): void
    {
        $otherTenant = Tenant::factory()->create();

        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);
        PaymentGateway::factory()->bankTransfer()->create([
            'tenant_id' => $otherTenant->id,
            'is_active' => true,
        ]);

        $methods = $this->paymentService->getActiveMethods($this->tenantId);

        $this->assertCount(1, $methods);
        $this->assertEquals($this->tenantId, (int) $methods->first()->tenant_id);
    }

    public function test_recovered_attempt_must_be_persisted_before_it_can_be_used(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenantId, 'grand_total' => '10.05']);
        $invoice = $this->createInvoiceForOrder($order);
        $intent = PaymentIntent::create([
            'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id, 'currency_id' => $order->currency_id,
            'amount' => '10.05', 'provider' => 'paymob', 'status' => PaymentIntentStatus::PROCESSING,
        ]);
        $blocked = true;
        Payment::creating(static function () use (&$blocked): ?bool {
            return $blocked ? false : null;
        });
        $attempts = app(PaymentAttemptRepositoryInterface::class);
        $refused = false;
        try {
            $attempts->publishRecovered($intent, PaymentGatewayProvider::PAYMOB, true);
        } catch (\RuntimeException) {
            $refused = true;
        }
        self::assertTrue($refused);
        self::assertFalse($attempts->hasPaymentForIntent($intent));

        $blocked = false;
        $payment = $attempts->publishRecovered($intent, PaymentGatewayProvider::PAYMOB, true);
        self::assertSame($payment->id, $attempts->intentMatches($intent)->sole()->id);
        self::assertSame('10.05', $payment->fresh()->amount);
        self::assertTrue($payment->fresh()->metadata['is_test']);
    }

    #[TestWith([PaymentIntent::class])]
    #[TestWith([Payment::class])]
    public function test_refused_manual_write_rolls_back_the_whole_payment_attempt(string $model): void
    {
        PaymentGateway::factory()->cod()->create(['tenant_id' => $this->tenantId, 'is_active' => true]);
        $order = Order::factory()->create(['tenant_id' => $this->tenantId, 'grand_total' => '10.05',
            'payment_status' => OrderPaymentStatus::PENDING]);
        $invoice = $this->createInvoiceForOrder($order);
        $blocked = true;
        $model::creating(static function () use (&$blocked): ?bool {
            return $blocked ? false : null;
        });
        $refused = false;
        try {
            $this->paymentService->initiate($invoice);
        } catch (\RuntimeException) {
            $refused = true;
        }
        self::assertTrue($refused);
        self::assertSame(0, Payment::where('invoice_id', $invoice->id)->count());
        self::assertSame(0, PaymentIntent::where('invoice_id', $invoice->id)->count());
        self::assertSame(OrderPaymentStatus::PENDING, $order->fresh()->payment_status);

        $blocked = false;
        $this->paymentService->initiate($invoice->fresh());
        $payment = Payment::where('invoice_id', $invoice->id)->sole();
        self::assertSame('10.05', $payment->amount);
        self::assertSame($payment->payment_intent_id, PaymentIntent::where('invoice_id', $invoice->id)->sole()->id);
    }

    public function test_initiate_with_cod_gateway_creates_awaiting_confirmation_payment(): void
    {
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '100.00',
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ]);
        $invoice = $this->createInvoiceForOrder($order);

        $result = $this->paymentService->initiate($invoice);

        $this->assertInstanceOf(PaymentInitiationResult::class, $result);
        $this->assertNull($result->redirectUrl);

        $payment = Payment::where('invoice_id', $invoice->id)->first();
        $this->assertNotNull($payment);
        $this->assertNull($payment->order_id);
        $this->assertEquals(PaymentStatus::AWAITING_CONFIRMATION, $payment->status);
        $this->assertEquals(PaymentGatewayProvider::COD, $payment->provider);
    }

    /**
     * 079-multi-vendor-checkout: the single computed external amount flows
     * into intent + payment, and the awaiting-confirmation mirror lands on
     * EVERY child order of the invoice, not just one.
     */
    public function test_initiate_with_cod_mirrors_awaiting_confirmation_onto_every_child_order(): void
    {
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $orderA = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '60.00',
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ]);
        $orderB = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $orderA->user_id,
            'grand_total' => '40.00',
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ]);
        $invoice = $this->createInvoiceForOrder($orderA, '100.00');
        $orderB->forceFill(['invoice_id' => $invoice->id])->save();

        $this->paymentService->initiate($invoice->fresh());

        $payment = Payment::where('invoice_id', $invoice->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals('100.00', (string) $payment->amount);
        $this->assertEquals('100.00', (string) $payment->paymentIntent->amount);
        $this->assertEquals(OrderPaymentStatus::AWAITING_CONFIRMATION, $orderA->fresh()->payment_status);
        $this->assertEquals(OrderPaymentStatus::AWAITING_CONFIRMATION, $orderB->fresh()->payment_status);
    }

    public function test_initiate_refuses_a_cancelled_invoice(): void
    {
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '100.00',
        ]);
        $invoice = $this->createInvoiceForOrder($order);
        $invoice->forceFill(['status' => InvoiceStatus::CANCELLED])->save();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cancelled');

        $this->paymentService->initiate($invoice->fresh());

        $this->assertEquals(0, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_initiate_refuses_an_invoice_with_no_open_child_order(): void
    {
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $order = Order::factory()->cancelled()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '100.00',
        ]);
        $invoice = $this->createInvoiceForOrder($order);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no open order');

        $this->paymentService->initiate($invoice);
    }

    public function test_initiate_zero_total_settles_immediately(): void
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '0.00',
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ]);
        $invoice = $this->createInvoiceForOrder($order, '0.00');

        $result = $this->paymentService->initiate($invoice);

        $this->assertEquals('paid', $result->status);

        $payment = Payment::where('invoice_id', $invoice->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals(PaymentStatus::PAID, $payment->status);
        $this->assertEquals(PaymentGatewayProvider::SYSTEM_CREDIT, $payment->provider);
        $this->assertEquals('0.00', (string) $payment->amount);
    }

    public function test_zero_total_settlement_is_idempotent(): void
    {
        // ensureZeroTotalSettlement(Order) is left untouched by
        // 079-multi-vendor-checkout for backward compatibility — still
        // operates on a single order directly, unrelated to the new
        // invoice-level initiate() path.
        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '0.00',
        ]);

        $this->paymentService->ensureZeroTotalSettlement($order);
        $this->paymentService->ensureZeroTotalSettlement($order);

        $this->assertEquals(
            1,
            Payment::where('order_id', $order->id)
                ->where('provider', PaymentGatewayProvider::SYSTEM_CREDIT)
                ->count(),
        );
    }

    public function test_initiate_non_zero_total_skips_zero_total_settlement(): void
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '50.00',
        ]);

        $this->paymentService->ensureZeroTotalSettlement($order);

        $this->assertEquals(
            0,
            Payment::where('order_id', $order->id)->count(),
        );
    }

    public function test_currency_mismatch_throws_typed_exception(): void
    {
        // Paymob only supports EGP; an invoice with a non-EGP currency should fail.
        PaymentGateway::factory()->paymob()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        // A real non-EGP currency row: an id that resolves to no currency at
        // all falls back to 'EGP' in resolveInvoiceCurrencyCode(), which is
        // exactly the case that does NOT mismatch.
        $usd = Currency::factory()->usd()->create();

        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '100.00',
            'currency_id' => $usd->id,
        ]);
        $invoice = $this->createInvoiceForOrder($order, '100.00', (int) $usd->id);

        $this->expectException(CurrencyMismatchException::class);
        $this->paymentService->initiate($invoice);
    }

    public function test_manual_gateway_accepts_any_currency(): void
    {
        // COD has an empty supportedCurrencies() — accepts any.
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '100.00',
            'currency_id' => 999,
        ]);
        $invoice = $this->createInvoiceForOrder($order, '100.00', 999);

        // Should NOT throw — manual gateways accept any currency.
        $result = $this->paymentService->initiate($invoice);
        $this->assertInstanceOf(PaymentInitiationResult::class, $result);
    }

    /**
     * Builds the minimal umbrella invoice for a single order — matching
     * what CheckoutService::checkout() actually produces for a
     * single-vendor cart (N=1 case) — and links the order back to it.
     */
    protected function createInvoiceForOrder(Order $order, ?string $grandTotal = null, ?int $currencyId = null): Invoice
    {
        $grandTotal ??= (string) $order->grand_total;
        $currencyId ??= (int) $order->currency_id;

        $invoice = Invoice::create([
            'tenant_id' => (int) $order->tenant_id,
            'invoice_number' => 'INV-TEST-'.$order->id.'-'.uniqid(),
            'series' => 'standard',
            'user_id' => $order->user_id,
            'idempotency_key' => 'idem-test-'.$order->id.'-'.uniqid(),
            'currency_id' => $currencyId,
            'subtotal' => $grandTotal,
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => $grandTotal,
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED,
            'issued_at' => now(),
        ]);

        $order->forceFill(['invoice_id' => $invoice->id])->save();

        return $invoice->fresh();
    }

    private function retainedPartialHandoff(Order $order): void
    {
        $parcel = Shipment::create(['tenant_id' => $this->tenantId, 'order_id' => $order->id, 'status' => 1]);
        ShipmentFulfillmentEvidence::create(['tenant_id' => $this->tenantId, 'order_id' => $order->id,
            'shipment_id' => $parcel->id, 'source' => 1, 'source_reference' => 'synthetic-payment-handoff',
            'source_key' => hash('sha256', 'synthetic-payment-'.$parcel->id), 'payload_hash' => str_repeat('b', 64),
            'status' => 6, 'is_test' => true, 'occurred_at' => now(), 'recorded_at' => now()]);
    }

    public function test_partial_test_handoff_blocks_replacement_before_whole_order_status_advances(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenantId, 'grand_total' => '100.00']);
        $invoice = $this->createInvoiceForOrder($order);
        $this->retainedPartialHandoff($order);
        try {
            $this->paymentService->initiate($invoice, 'cod');
            self::fail('A partial retained physical obligation freezes payment replacement.');
        } catch (\InvalidArgumentException $error) {
            self::assertSame(__('payment::app.payment-terms-frozen'), $error->getMessage());
        }
        self::assertSame(0, Payment::count());
        self::assertSame(0, PaymentIntent::count());
        self::assertSame(OrderPaymentStatus::PENDING, $order->fresh()->payment_status);
    }

    public function test_online_result_cannot_publish_new_payment_if_handoff_arrives_during_provider_call(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenantId, 'grand_total' => '100.00']);
        $invoice = $this->createInvoiceForOrder($order);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        $driver = \Mockery::mock(PaymentGatewayInterface::class);
        $driver->shouldReceive('capabilities')->andReturn(new GatewayCapabilities(
            GatewayKind::ONLINE, true, true, false));
        $driver->shouldReceive('supportedCurrencies')->andReturn([]);
        $level = DB::transactionLevel();
        $driver->shouldReceive('createIntent')->once()->andReturnUsing(function () use ($order, $level): array {
            self::assertSame($level, DB::transactionLevel(), 'Provider call must not hold publication locks.');
            $this->retainedPartialHandoff($order);

            return ['provider_intent_id' => 'test-blocked-provider-intent', 'redirect_url' => 'https://example.test/unpublished',
                'client_secret_reference' => 'test-not-a-real-secret', 'is_test' => true];
        });
        $this->app->instance('payment-gateway.paymob', $driver);
        try {
            $this->paymentService->initiate($invoice, 'paymob');
            self::fail('Provider result cannot replace frozen collection terms.');
        } catch (\InvalidArgumentException $error) {
            self::assertSame(__('payment::app.payment-terms-frozen'), $error->getMessage());
        }
        self::assertSame(0, Payment::count());
        $intent = PaymentIntent::firstOrFail();
        self::assertSame('test-blocked-provider-intent', $intent->provider_intent_id);
        self::assertTrue($intent->metadata['requires_reconciliation']);
        self::assertSame(PaymentIntentStatus::PROCESSING, $intent->status);
        self::assertSame(OrderPaymentStatus::PENDING, $order->fresh()->payment_status);
    }

    public static function paymentLanguages(): array
    {
        return [['en'], ['ar']];
    }

    #[DataProvider('paymentLanguages')]
    public function test_replacement_attempt_is_blocked_after_recorded_handoff_even_if_display_status_was_reset(string $locale): void
    {
        app()->setLocale($locale);
        $order = Order::factory()->create(['tenant_id' => $this->tenantId, 'currency_id' => 1]);
        $invoice = $this->createInvoiceForOrder($order);
        $order->statusHistory()->create(['tenant_id' => $this->tenantId, 'from_status' => 'processing',
            'to_status' => 'shipped', 'created_at' => now()]);
        $before = Payment::count();
        try {
            $this->paymentService->initiate($invoice, 'cod');
            self::fail('Expected frozen payment terms');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(__('payment::app.payment-terms-frozen'), $e->getMessage());
        }
        self::assertSame($before, Payment::count());
    }

    public function test_a_refused_order_update_rolls_back_system_credit(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenantId, 'grand_total' => '0.00']);
        Order::updating(static fn (): bool => false);
        try {
            $this->paymentService->ensureZeroTotalSettlement($order);
            self::fail('A settlement cannot succeed without the paid order.');
        } catch (\RuntimeException $e) {
            self::assertSame('Order payment status was not persisted.', $e->getMessage());
        }
        self::assertFalse(Payment::where('order_id', $order->id)->exists());
        self::assertNotSame(OrderPaymentStatus::PAID, $order->refresh()->payment_status);
    }
}
