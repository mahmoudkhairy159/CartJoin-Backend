<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Exceptions\InvoicePaymentUnavailable;
use Modules\Payment\App\Jobs\ReconcilePaymentWork;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Models\PaymentReconciliationCase;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ProviderObservation;
use Modules\Payment\App\Reconciliation\ProviderReconciliationEvidenceInterface;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Payment\App\Services\PaymentReconciliationCheck;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, US2 (REQ-079-006): one payment charges the whole
 * invoice in a single gateway transaction. A 3-order invoice must still
 * produce exactly ONE `Payment` row — keyed by `invoice_id`, with `order_id`
 * left null — for the full invoice amount. The buyer is never shown N
 * payment prompts for one checkout.
 *
 * `payments.order_id` is deliberately null rather than "the first order":
 * populating it would misrepresent which order the money belongs to
 * (data-model.md, validation rules).
 */
class InvoiceLevelPaymentTest extends TestCase
{
    use RefreshDatabase;

    private PaymentServiceInterface $payments;

    private Tenant $tenant;

    private int $tenantId;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->payments = app(PaymentServiceInterface::class);
        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenantId]);

        // PaymentService writes through tenant-scoped repositories, whose
        // predicate fails closed without a resolved tenant.
        app(TenantContextInterface::class)->initialize(
            $this->tenant,
            Surface::CUSTOMER,
            Origin::UNIT_OF_WORK,
        );

        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);
    }

    public function test_paying_a_three_order_invoice_creates_exactly_one_payment_for_the_full_invoice_amount(): void
    {
        $orders = [
            $this->createOrder('30.00'),
            $this->createOrder('45.00'),
            $this->createOrder('25.00'),
        ];
        $invoice = $this->createInvoiceForOrders($orders);

        $this->payments->initiate($invoice);

        // Exactly one payment row exists — for the invoice, in the whole
        // database, not one per vendor order.
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());

        $payment = Payment::where('invoice_id', $invoice->id)->firstOrFail();

        $this->assertSame((int) $invoice->id, (int) $payment->invoice_id);
        $this->assertNull($payment->order_id, 'A checkout-originated payment must not claim a single order.');

        // Full invoice amount, compared as an exact decimal string.
        $this->assertSame('100.00', (string) $invoice->grand_total);
        $this->assertSame((string) $invoice->grand_total, (string) $payment->amount);

        // No order-scoped payment was created for any child order.
        foreach ($orders as $order) {
            $this->assertSame(0, Payment::where('order_id', $order->id)->count());
        }
    }

    /**
     * The payment intent is invoice-keyed too — `payment_intents.order_id`
     * needed the same treatment as `payments.order_id` (a detail research.md
     * did not anticipate; see tasks.md's Implementation Status).
     */
    public function test_the_payment_intent_is_keyed_by_invoice_with_a_null_order_id(): void
    {
        $orders = [$this->createOrder('60.00'), $this->createOrder('40.00')];
        $invoice = $this->createInvoiceForOrders($orders);

        $this->payments->initiate($invoice);

        $this->assertSame(1, PaymentIntent::count());

        $intent = PaymentIntent::firstOrFail();
        $this->assertSame((int) $invoice->id, (int) $intent->invoice_id);
        $this->assertNull($intent->order_id);
        $this->assertSame((string) $invoice->grand_total, (string) $intent->amount);
    }

    /**
     * Initiating against the invoice moves EVERY child order's payment
     * status together — a manual (COD) gateway parks them all on
     * awaiting-confirmation, never just the first group's order.
     */
    public function test_initiating_payment_moves_every_child_orders_payment_status(): void
    {
        $orders = [
            $this->createOrder('10.00'),
            $this->createOrder('20.00'),
            $this->createOrder('30.00'),
        ];
        $invoice = $this->createInvoiceForOrders($orders);

        $this->payments->initiate($invoice);

        foreach ($orders as $order) {
            $this->assertSame(
                OrderPaymentStatus::AWAITING_CONFIRMATION,
                $order->fresh()->payment_status,
                "Order {$order->order_number} must mirror the invoice-level payment state.",
            );
        }
    }

    /**
     * A zero-total invoice settles immediately through system_credit, still
     * as a single invoice-keyed payment — distinct from the untouched,
     * order-based `ensureZeroTotalSettlement()`.
     */
    public function test_a_zero_total_multi_order_invoice_settles_as_one_invoice_keyed_payment(): void
    {
        $orders = [$this->createOrder('0.00'), $this->createOrder('0.00')];
        $invoice = $this->createInvoiceForOrders($orders);

        $result = $this->payments->initiate($invoice);

        $this->assertSame('paid', $result->status);
        $this->assertSame(1, Payment::count());

        $payment = Payment::firstOrFail();
        $this->assertSame((int) $invoice->id, (int) $payment->invoice_id);
        $this->assertNull($payment->order_id);
        $this->assertSame(PaymentGatewayProvider::SYSTEM_CREDIT, $payment->provider);
        $this->assertSame('0.00', (string) $payment->amount);
    }

    /**
     * A second initiation attempt for the same invoice is refused rather
     * than silently creating a second gateway-side charge for one checkout.
     */
    public function test_a_second_initiation_for_the_same_invoice_is_refused(): void
    {
        $invoice = $this->createInvoiceForOrders([$this->createOrder('50.00')]);

        $this->payments->initiate($invoice);

        $this->expectException(\InvalidArgumentException::class);

        try {
            $this->payments->initiate($invoice->fresh());
        } finally {
            $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());
        }
    }

    public function test_online_payment_with_a_changed_payable_is_kept_for_reconciliation_only(): void
    {
        $cancelledOrder = $this->createOrder('30.00');
        $liveOrder = $this->createOrder('45.00');
        $invoice = $this->createInvoiceForOrders([$cancelledOrder, $liveOrder]);
        $driver = $this->createMock(PaymentGatewayInterface::class);
        $driver->method('capabilities')->willReturn(new GatewayCapabilities(GatewayKind::ONLINE, true, true, false));
        $driver->method('supportedCurrencies')->willReturn([]);
        $driver->expects($this->once())->method('createIntent')->willReturnCallback(function ($gateway, array $payload) use ($cancelledOrder, $invoice): array {
            $this->assertSame('75.00', $payload['amount']);
            $cancelledOrder->update(['status' => OrderStatus::CANCELLED]);
            $invoice->update(['amount_credited' => '30.00']);

            return [
                'provider_intent_id' => 'remote-before-cancellation',
                'redirect_url' => 'https://example.test/payment',
                'client_secret_reference' => 'client-before-cancellation',
            ];
        });
        $this->app->instance('payment-gateway.cod', $driver);

        $this->expectException(InvoicePaymentUnavailable::class);
        $this->expectExceptionMessage('The amount due changed');
        try {
            $this->payments->initiate($invoice, PaymentGatewayProvider::COD->value);
        } finally {
            $this->assertSame(0, Payment::where('invoice_id', $invoice->id)->count());
            $intent = PaymentIntent::where('invoice_id', $invoice->id)->sole();
            $this->assertSame(PaymentIntentStatus::PROCESSING, $intent->status);
            $this->assertSame('remote-before-cancellation', $intent->provider_intent_id);
            $this->assertTrue($intent->metadata['requires_reconciliation']);
            $case = PaymentReconciliationCase::where('tenant_id', $this->tenantId)
                ->where('payment_intent_id', $intent->id)->sole();
            $this->assertSame('hosted_publication_incomplete', $case->reason);
        }
    }

    public function test_ambiguous_hosted_submission_stays_blocked_and_only_exact_evidence_can_recover_it(): void
    {
        Http::preventStrayRequests();
        $currency = Currency::factory()->create(['code' => 'EGP']);
        $order = $this->createOrder('50.00');
        $order->update(['currency_id' => $currency->id]);
        $invoice = $this->createInvoiceForOrders([$order]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => true]);
        $driver = $this->createMock(PaymentGatewayInterface::class);
        $driver->method('capabilities')->willReturn(new GatewayCapabilities(GatewayKind::ONLINE, true, true, false));
        $driver->method('supportedCurrencies')->willReturn([]);
        $driver->expects($this->once())->method('createIntent')->willThrowException(new \RuntimeException('Connection interrupted'));
        $this->app->instance('payment-gateway.paymob', $driver);

        $this->assertThrows(fn () => $this->payments->initiate($invoice, 'paymob'), \RuntimeException::class);
        $intent = PaymentIntent::where('tenant_id', $this->tenantId)->sole();
        $case = PaymentReconciliationCase::where('tenant_id', $this->tenantId)->sole();
        $this->assertSame('reconciling', $this->payments->customerInvoicePaymentAction($invoice->id, $this->tenantId, $this->buyer->id)['state']);
        $this->assertSame('hosted_submission_unknown', $case->reason);
        $this->assertSame('authoritative_provider_evidence_unavailable', app(PaymentReconciliationCheck::class)->check($case, null, 'operator-hint')->reason);
        $this->assertSame(0, Payment::where('tenant_id', $this->tenantId)->count());

        $retainedBinding = $intent->metadata['provider_binding_fingerprint'];
        foreach ([['verified-payment-1', 'wrong-binding'], [' ', $retainedBinding], ['verified-payment-1', $retainedBinding]] as [$identity, $binding]) {
            $evidence = $this->createMock(ProviderReconciliationEvidenceInterface::class);
            $evidence->method('lookup')->willReturn(new ProviderObservation(
                evidenceId: $identity, tenantId: $this->tenantId, provider: 'paymob', bindingFingerprint: $binding,
                isTest: false, status: 'captured', amount: '50.00', currency: 'EGP', providerIntentId: 'restored-intent',
                providerTransactionId: 'restored-txn', merchantAttemptReference: $intent->metadata['merchant_attempt_reference'],
            ));
            $this->app->instance(ProviderReconciliationEvidenceInterface::class, $evidence);
            $result = app(PaymentReconciliationCheck::class)->check($case, null, 'operator-hint');
            if ($binding === 'wrong-binding' || trim($identity) === '') {
                $this->assertSame('needs_review', $result->state);
                $this->assertSame(0, Payment::where('tenant_id', $this->tenantId)->count());
            }
        }

        $this->assertSame('resolved', $result->state);
        $this->assertSame(PaymentStatus::PAID, Payment::where('tenant_id', $this->tenantId)->sole()->status);
        $this->assertSame('restored-intent', $intent->fresh()->provider_intent_id);
        $this->assertSame('resolved', app(PaymentReconciliationCheck::class)->check($case, null, 'operator-hint')->state);
        $this->assertSame(1, Payment::where('tenant_id', $this->tenantId)->count());
        Http::assertNothingSent();
    }

    public function test_definitive_decline_has_durable_child_cleanup_and_invoice_finalization(): void
    {
        Http::preventStrayRequests();
        config(['payment.test_adapter_enabled' => true]);
        Event::fake([PaymentFailed::class, OrderCancelled::class]);
        $first = $this->createOrder('25.00');
        $second = $this->createOrder('75.00');
        $invoice = $this->createInvoiceForOrders([$first, $second]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => true]);

        $attempt = $this->payments->initiate($invoice, 'paymob');
        app(TestPaymentServiceInterface::class)->simulate($attempt->paymentId, $this->buyer->id, (string) Str::uuid(), 'failed');
        $this->assertSame(2, PaymentReconciliationCase::where('kind', ReconciliationKind::DECLINE_CLEANUP->value)->count());
        $this->assertSame(OrderStatus::PENDING, $second->fresh()->status);
        $this->assertSame('closed', $this->payments->customerInvoicePaymentAction($invoice->id, $this->tenantId, $this->buyer->id)['state']);

        // This stands in for the last child committing before the ordinary invoice listener can run.
        app(OrderServiceInterface::class)->failOrder($first, 'Verified provider decline.');
        app(OrderServiceInterface::class)->failOrder($second, 'Verified provider decline.');
        $this->assertSame(InvoiceStatus::ISSUED, $invoice->fresh()->status);
        app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);
        app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);

        $this->assertSame(InvoiceStatus::CANCELLED, $invoice->fresh()->status);
        $this->assertSame(['resolved', 'resolved', 'resolved'], PaymentReconciliationCase::orderBy('id')->get()->pluck('state')->all());
        Http::assertNothingSent();
    }

    public function test_sweeper_discovers_an_aged_undispatched_intent_once(): void
    {
        $intent = PaymentIntent::create([
            'tenant_id' => $this->tenantId, 'provider' => 'paymob', 'status' => PaymentIntentStatus::PENDING,
            'currency_id' => 1, 'amount' => '10.00',
        ]);
        $intent->forceFill(['created_at' => now()->subMinutes(11)])->saveQuietly();
        app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);
        app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);
        $case = app(CaseLedger::class)->query('payment')->where('tenant_id', $this->tenantId)->sole();
        $this->assertSame('hosted_attempt_unknown', $case->kind);
        $this->assertSame($intent->id, $case->payment_intent_id);
        $this->assertSame('needs_review', $case->state);
        $this->assertSame(0, Payment::where('tenant_id', $this->tenantId)->count());
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    private function createOrder(string $grandTotal): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $this->buyer->id,
            'grand_total' => $grandTotal,
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ]);
    }

    /**
     * The umbrella invoice for N orders, built the way
     * `InvoiceService::issueForOrders()` does — totals are the verbatim
     * bcmath sum of the orders' own frozen totals, never recomputed.
     *
     * @param  list<Order>  $orders
     */
    private function createInvoiceForOrders(array $orders): Invoice
    {
        $grandTotal = '0.00';
        foreach ($orders as $order) {
            $grandTotal = bcadd($grandTotal, (string) $order->grand_total, 2);
        }

        $invoice = Invoice::create([
            'tenant_id' => $this->tenantId,
            'invoice_number' => 'INV-TEST-'.uniqid(),
            'series' => 'standard',
            'user_id' => $this->buyer->id,
            'idempotency_key' => 'idem-invoice-payment-'.uniqid(),
            'currency_id' => (int) $orders[0]->currency_id,
            'subtotal' => $grandTotal,
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => $grandTotal,
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED,
            'issued_at' => now(),
        ]);

        foreach ($orders as $order) {
            $order->forceFill(['invoice_id' => $invoice->id])->save();
        }

        return $invoice->fresh();
    }
}
