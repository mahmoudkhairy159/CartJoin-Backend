<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\CheckoutSessionInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\CheckoutSession;
use Modules\Invoice\App\Models\Invoice;
use Modules\Notification\App\Jobs\SendNotificationJob;
use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Contracts\PaymentOperationInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Exceptions\InvoicePaymentUnavailable;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Jobs\ReconcilePaymentWork;
use Modules\Payment\App\Jobs\ResumeCheckoutPayments;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Models\PaymentIntentOrderAllocation;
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

    public function test_draft_checkout_reads_surviving_totals_and_tenders_in_one_snapshot(): void
    {
        $legacy = $this->createOrder('25.00');
        $current = $this->createOrder('40.00');
        $cancelled = $this->createOrder('90.00');
        $invoice = $this->createInvoiceForOrders([$legacy, $current, $cancelled]);
        $invoice->invoice_number = null;
        $legacy->forceFill(['pricing_snapshot_version' => 3, 'loyalty_discount_total' => '4.00', 'wallet_total' => '5.00'])->save();
        $current->forceFill(['pricing_snapshot_version' => 4, 'loyalty_discount_total' => '6.00', 'gift_card_total' => '2.00'])->save();
        $cancelled->forceFill(['status' => OrderStatus::CANCELLED, 'wallet_total' => '10.00'])->save();

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            DB::transaction(fn () => app(PaymentOperationInterface::class)->stage($invoice, 'cod'));
            $aggregates = collect(DB::getQueryLog())->filter(
                fn (array $query) => str_contains(strtolower($query['query']), 'sum(')
                    && str_contains($query['query'], 'orders')
            );
        } finally {
            DB::disableQueryLog();
        }

        $this->assertDatabaseHas('checkout_payment_operations', [
            'invoice_id' => $invoice->id, 'tenant_id' => $this->tenantId, 'amount' => '52.00',
        ]);
        $this->assertCount(1, $aggregates);
    }

    public function test_dispatch_requires_the_same_mixed_version_cod_balance_as_checkout(): void
    {
        $legacy = $this->createOrder('25.00');
        $current = $this->createOrder('40.00');
        $invoice = $this->createInvoiceForOrders([$legacy, $current]);
        $legacy->forceFill(['pricing_snapshot_version' => 3, 'loyalty_discount_total' => '4.00', 'wallet_total' => '5.00'])->save();
        $current->forceFill(['pricing_snapshot_version' => 4, 'loyalty_discount_total' => '6.00', 'gift_card_total' => '2.00',
            'currency_id' => $invoice->currency_id])->save();
        $payment = Payment::factory()->cod()->awaitingConfirmation()->create([
            'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id, 'order_id' => null,
            'currency_id' => $invoice->currency_id, 'amount' => '52.00',
        ]);
        $policy = app(FulfillmentPaymentPolicyInterface::class);

        self::assertTrue($policy->mayRelease($current));
        self::assertTrue($policy->mayRelease($legacy));
        $payment->update(['amount' => '58.00']);
        self::assertFalse($policy->mayRelease($current));
        $payment->update(['amount' => '48.00']);
        self::assertFalse($policy->mayRelease($legacy));
    }

    public function test_checkout_history_batches_terminal_payments_and_preserves_capture_priority(): void
    {
        $history = app(CheckoutSessionInterface::class);
        $read = function () use ($history): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $rows = $history->recover($this->tenantId, $this->buyer->id, null)['checkouts'];

                return [$rows, count(DB::getQueryLog())];
            } finally {
                DB::disableQueryLog();
            }
        };

        $expected = [];
        foreach ([
            [InvoiceStatus::PAID, PaymentStatus::PAID],
            [InvoiceStatus::PARTIALLY_CREDITED, PaymentStatus::PARTIAL_REFUND],
            [InvoiceStatus::CREDITED, PaymentStatus::REFUNDED],
            [InvoiceStatus::CANCELLED, PaymentStatus::EXPIRED],
            [InvoiceStatus::CANCELLED, null],
        ] as [$status, $payment]) {
            $order = $this->createOrder('20.00');
            $invoice = $this->createInvoiceForOrders([$order]);
            $session = CheckoutSession::create([
                'tenant_id' => $this->tenantId, 'user_id' => $this->buyer->id, 'cart_id' => 1,
                'public_id' => (string) Str::uuid(), 'purchase_cycle' => (string) Str::uuid(),
                'basket_version' => 1, 'expires_at' => now()->addMinutes(30),
            ]);
            $session->forceFill(['confirmed_at' => now()])->save();
            // Seed the historical link directly. Numbered invoices are immutable through the model.
            DB::table('invoices')->where('id', $invoice->id)->update([
                'status' => $status->value, 'checkout_session_id' => $session->public_id,
            ]);
            $attempts = Payment::factory()->state([
                'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id, 'order_id' => null,
                'currency_id' => $invoice->currency_id, 'amount' => '20.00',
            ]);
            if ($payment === PaymentStatus::EXPIRED) {
                $attempts->create(['status' => PaymentStatus::FAILED]);
            }
            if ($payment !== null) {
                $attempt = $attempts->create(['status' => $payment]);
                if ($payment === PaymentStatus::PAID) {
                    $attempt->replicate()->fill(['status' => PaymentStatus::FAILED])->save();
                }
            } else {
                // A mismatched historical link must not contribute another tenant's capture.
                $foreign = $attempts->create(['status' => PaymentStatus::PAID]);
                DB::table('payments')->where('id', $foreign->id)->update(['tenant_id' => Tenant::factory()->create()->id]);
            }
            $expected[$invoice->id] = $payment?->value;
            if (count($expected) === 1) {
                [, $one] = $read();
            }
        }

        [$rows, $many] = $read();
        $this->assertSame(array_reverse($expected, true), array_column($rows, 'payment_status', 'invoice_id'));
        $this->assertSame(array_fill(0, count($expected), false), array_column($rows, 'can_retry'));
        $this->assertSame($one, $many, 'Adding completed purchases should not issue extra queries.');

        $open = $this->createInvoiceForOrders([$this->createOrder('20.00')]);
        $operations = app(PaymentOperationInterface::class);
        $mixed = $operations->summaries($this->tenantId, [$open, $invoice->refresh()]);
        $this->assertSame($operations->summary($open), $mixed[$open->id]);
        $this->assertSame(['payment_status' => null, 'can_retry' => false], $mixed[$invoice->id]);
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

    public function test_worker_recovers_committed_checkout_once_after_process_dies_before_dispatch(): void
    {
        Http::preventStrayRequests();
        Queue::fake([SendNotificationJob::class]);
        config(['notification.live_email_enabled' => false, 'notification.live_push_enabled' => false]);
        $invoice = $this->createInvoiceForOrders([$this->createOrder('30.00'), $this->createOrder('20.00')]);
        $operations = app(PaymentOperationInterface::class);
        DB::transaction(fn () => $operations->stage($invoice, 'cod'));
        $this->assertSame('pending', $operations->status($invoice)->status);
        $this->assertSame(['payment_status' => 'pending', 'can_retry' => false], $operations->summary($invoice));
        $this->assertFalse($operations->canRetry($invoice));
        $this->assertDatabaseCount('payments', 0);
        // Simulate a process stopping before after-commit callbacks run.
        $operation = DB::table('checkout_payment_operations')->where('invoice_id', $invoice->id);
        $operation->update(['notified_at' => null]);

        $this->travel(3)->minutes();
        app()->call([new ResumeCheckoutPayments($this->tenantId + 1), 'handle']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        app()->call([new ResumeCheckoutPayments($this->tenantId), 'handle']);
        $this->assertNotNull($operation->value('notified_at'));
        // Crash after delivery but before its receipt. Both vendor events
        // will be redelivered, but the buyer has one notice per channel.
        $operation->update(['notified_at' => null]);
        app()->call([new ResumeCheckoutPayments($this->tenantId), 'handle']);
        $this->assertDatabaseCount('notification_deliveries', 2);
        $this->assertSame('awaiting_confirmation', $operations->status($invoice)->status);
        $this->assertSame('50.00', Payment::sole()->amount);
        $this->assertSame(Payment::sole()->id, $operations->status($invoice)->paymentId);
        $this->assertSame(PaymentIntent::sole()->id, Payment::sole()->payment_intent_id);
        $this->assertDatabaseCount('checkout_payment_operations', 1);
        $this->assertFalse($operations->canRetry($invoice));
        Http::assertNothingSent();
    }

    public function test_malformed_inquiry_cannot_become_a_definitive_decline(): void
    {
        foreach ([null, 'error', [], 2, ''] as $invalid) {
            self::assertFalse(PaymobGateway::isTransactionShape(['id' => 23, 'success' => $invalid]));
            self::assertFalse(PaymobGateway::isTransactionShape(['id' => 23, 'success' => false, 'pending' => $invalid]));
        }
        self::assertTrue(PaymobGateway::isTransactionShape(['id' => '23', 'success' => false, 'pending' => false]));
    }

    public function test_invoice_reassigned_before_payment_lock_blocks_stale_buyer(): void
    {
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00')]);
        $newOwner = User::factory()->create(['tenant_id' => $this->tenantId]);
        Invoice::whereKey($invoice->id)->update(['user_id' => $newOwner->id]);
        $this->assertThrows(fn () => $this->payments->initiate($invoice, 'cod'), ModelNotFoundException::class);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_intents', 0);
    }

    public function test_missing_gateway_blocks_automatic_initiation_until_explicit_eligible_resume(): void
    {
        Http::preventStrayRequests();
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00')]);
        $operations = app(PaymentOperationInterface::class);
        $gateway = PaymentGateway::sole();
        $gateway->update(['is_active' => false]);
        DB::transaction(fn () => $operations->stage($invoice, 'cod'));
        $this->assertThrows(fn () => $this->payments->initiate($invoice, 'cod'), \InvalidArgumentException::class);
        $this->assertFalse($operations->canRetry($invoice));
        $gateway->update(['is_active' => true]);
        $this->travel(3)->minutes();
        app()->call([new ResumeCheckoutPayments($this->tenantId), 'handle']);
        $this->assertDatabaseCount('payment_intents', 0);
        $this->assertTrue($operations->canRetry($invoice));
        $this->payments->resumeCustomerInvoicePayment($invoice->id, $this->tenantId, $this->buyer->id);
        $this->assertDatabaseCount('payments', 1);
        $this->assertFalse($operations->canRetry($invoice));
        Http::assertNothingSent();
    }

    public function test_provider_acceptance_then_lost_response_is_inquired_by_original_reference_without_recharging(): void
    {
        Http::preventStrayRequests();
        Event::fake([PaymentSucceeded::class]);
        $order = $this->createOrder('50.00');
        $order->update(['currency_id' => Currency::factory()->create(['code' => 'EGP'])->id]);
        $invoice = $this->createInvoiceForOrders([$order]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        $operations = app(PaymentOperationInterface::class);
        DB::transaction(fn () => $operations->stage($invoice, 'paymob'));
        $transactions = [];
        $level = DB::transactionLevel();
        Http::fake(function ($request) use (&$transactions, $level) {
            $this->assertSame($level, DB::transactionLevel());
            if (str_ends_with($request->url(), '/auth/tokens')) {
                return Http::response(['token' => 'local-only']);
            }
            $reference = $request['merchant_order_id'];
            if (str_ends_with($request->url(), '/transaction_inquiry')) {
                return Http::response(collect($transactions)->firstWhere('order.merchant_order_id', $reference) ?? []);
            }
            $this->assertStringEndsWith('/ecommerce/orders', $request->url());
            $this->assertSame(PaymentIntent::sole()->metadata['merchant_attempt_reference'], $reference);
            $transactions[] = ['id' => 789, 'success' => true, 'pending' => false, 'amount_cents' => 5000,
                'currency' => 'EGP', 'order' => ['id' => 123, 'merchant_order_id' => $reference]];
            throw new \RuntimeException('Response dropped after acceptance');
        });
        $this->assertThrows(fn () => $this->payments->initiate($invoice, 'paymob'), \RuntimeException::class);
        $this->assertSame('review', $operations->status($invoice)->status);
        $this->assertSame(['payment_status' => 'review', 'can_retry' => false], $operations->summary($invoice));
        $this->assertFalse($operations->canRetry($invoice));
        $this->assertSame('reconciling', $this->payments->resumeCustomerInvoicePayment($invoice->id, $this->tenantId, $this->buyer->id)['state']);
        $this->travel(12)->minutes();
        foreach (range(1, 2) as $pass) {
            app()->call([new ResumeCheckoutPayments($this->tenantId), 'handle']);
            app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);
        }
        $this->assertCount(1, $transactions);
        $this->assertSame(PaymentStatus::PAID, Payment::sole()->status);
        $this->assertSame('paid', $operations->status($invoice)->status);
        $this->assertSame('resolved', PaymentReconciliationCase::sole()->state);
        $this->assertFalse($operations->canRetry($invoice));
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
    }

    public function test_unknown_inquiry_cannot_expire_a_pending_payment_or_authorize_retry(): void
    {
        Http::preventStrayRequests();
        config(['payment.test_adapter_enabled' => true, 'payment.expiry_inquiry_max_attempts' => 1]);
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00')]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        $this->payments->initiate($invoice, 'paymob');
        $this->travel(2)->hours();
        $this->payments->expireStalePayments($this->tenantId);
        $this->payments->expireStalePayments($this->tenantId);
        $this->assertSame(1, (int) Payment::sole()->inquiry_attempts);
        $this->assertSame(PaymentStatus::PENDING, Payment::sole()->status);
        $this->assertSame('review', app(PaymentOperationInterface::class)->status($invoice)->status);
        $this->assertFalse($this->payments->invoicePaymentStatus($invoice->id, $this->tenantId, $this->buyer->id)['can_retry']);
        $this->assertSame('reconciling', $this->payments->resumeCustomerInvoicePayment($invoice->id, $this->tenantId, $this->buyer->id)['state']);
        $this->assertDatabaseCount('payment_intents', 1);
        Http::assertNothingSent();
    }

    public function test_hosted_checkout_uses_only_addresses_in_the_invoice_workspace_even_when_preloaded(): void
    {
        $order = $this->createOrder('20.00');
        $invoice = $this->createInvoiceForOrders([$order]);
        app(TenantContextInterface::class)->central(function () use ($order, $invoice): void {
            $other = Tenant::factory()->create();
            OrderAddress::factory()->billing()->create(['order_id' => $order->id, 'tenant_id' => $other->id]);
            OrderAddress::factory()->shipping()->create([
                'order_id' => $order->id, 'tenant_id' => $this->tenantId, 'address_line_1' => 'Owned address',
            ]);
            $invoice->load('orders.addresses');
        });
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        $driver = $this->createMock(PaymentGatewayInterface::class);
        $driver->method('capabilities')->willReturn(new GatewayCapabilities(GatewayKind::ONLINE, true, true, false));
        $driver->method('supportedCurrencies')->willReturn([]);
        $driver->expects(self::once())->method('createIntent')->willReturnCallback(function ($gateway, array $payload): array {
            self::assertSame('Owned address', $payload['shipping_data']['street']);
            self::assertSame([], $payload['billing_data']);

            return ['provider_intent_id' => 'local-reference', 'client_secret_reference' => null,
                'redirect_url' => 'https://checkout.example.test'];
        });
        $this->app->instance('payment-gateway.paymob', $driver);
        $this->payments->initiate($invoice, 'paymob');
    }

    public function test_status_poll_uses_one_provider_inquiry_per_thirty_seconds(): void
    {
        Http::preventStrayRequests();
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00')]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        $driver = $this->createMock(PaymentGatewayInterface::class);
        $driver->method('capabilities')->willReturn(new GatewayCapabilities(GatewayKind::ONLINE, true, true, false));
        $driver->method('supportedCurrencies')->willReturn([]);
        $driver->expects(self::once())->method('createIntent')->willReturn([
            'provider_intent_id' => '42', 'client_secret_reference' => null,
            'redirect_url' => 'https://checkout.example.test',
        ]);
        $driver->expects(self::exactly(2))->method('lookupTransaction')->willReturn(null);
        $this->app->instance('payment-gateway.paymob', $driver);
        $this->payments->initiate($invoice, 'paymob');
        foreach ([31, 3, 27] as $elapsed) {
            $this->travel($elapsed)->seconds();
            $status = $this->payments->invoicePaymentStatus($invoice->id, $this->tenantId, $this->buyer->id);
            self::assertFalse($status['can_retry']);
        }
        Http::assertNothingSent();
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
        config(['payment.test_adapter_enabled' => true, 'payment.decline_retry_window_hours' => 24]);
        Event::fake([PaymentFailed::class, OrderCancelled::class]);
        $first = $this->createOrder('25.00');
        $second = $this->createOrder('75.00');
        $invoice = $this->createInvoiceForOrders([$first, $second]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => true]);

        $attempt = $this->payments->initiate($invoice, 'paymob');
        app(TestPaymentServiceInterface::class)->simulate($attempt->paymentId, $this->buyer->id, (string) Str::uuid(), 'failed');
        $this->assertSame(2, PaymentReconciliationCase::where('kind', ReconciliationKind::DECLINE_CLEANUP->value)->count());
        $this->assertSame(OrderStatus::PENDING, $second->fresh()->status);
        $this->assertTrue(app(PaymentOperationInterface::class)->canRetry($invoice));
        $this->travel(24)->hours();
        config(['payment.decline_retry_window_hours' => 48]); // Existing deadlines do not move.
        $this->assertFalse(app(PaymentOperationInterface::class)->canRetry($invoice));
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

    public function test_only_explicit_retry_may_start_a_new_attempt_after_confirmed_decline(): void
    {
        Http::preventStrayRequests();
        config(['payment.test_adapter_enabled' => true, 'payment.decline_retry_window_hours' => 24]);
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00')]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        DB::transaction(fn () => app(PaymentOperationInterface::class)->stage($invoice, 'paymob'));
        $original = $this->payments->initiate($invoice, 'paymob');
        app(TestPaymentServiceInterface::class)->simulate($original->paymentId, $this->buyer->id, (string) Str::uuid(), 'failed');
        $this->assertTrue(app(PaymentOperationInterface::class)->canRetry($invoice));
        $this->assertThrows(fn () => $this->payments->initiate($invoice, 'paymob'), InvoicePaymentUnavailable::class);
        $this->travel(23)->hours();
        app()->call([new ResumeCheckoutPayments($this->tenantId), 'handle']);
        $this->assertDatabaseCount('payments', 1);
        $retry = $this->payments->resumeCustomerInvoicePayment($invoice->id, $this->tenantId, $this->buyer->id, 'paymob');
        $this->assertNotSame($original->paymentId, $retry['payment_id']);
        $this->assertSame($retry, $this->payments->resumeCustomerInvoicePayment($invoice->id, $this->tenantId, $this->buyer->id));
        app(TestPaymentServiceInterface::class)->simulate($retry['payment_id'], $this->buyer->id, (string) Str::uuid(), 'succeeded');
        $this->travel(2)->hours();
        app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);
        $this->assertDatabaseCount('payments', 2);
        $this->assertSame(1, Payment::whereNotNull('paid_at')->count());
        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
        $this->assertSame(OrderStatus::CONFIRMED, Order::sole()->status);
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

    public function test_unresolved_first_batch_cannot_hide_later_abandoned_operations(): void
    {
        Http::preventStrayRequests();
        foreach (range(1, 51) as $index) {
            PaymentIntent::create([
                'tenant_id' => $this->tenantId, 'provider' => 'paymob', 'status' => PaymentIntentStatus::PENDING,
                'currency_id' => 1, 'amount' => '10.00',
            ]);
        }
        $this->travel(11)->minutes();
        app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);
        $this->assertDatabaseCount('payment_reconciliation_cases', 50);
        app()->call([new ReconcilePaymentWork($this->tenantId), 'handle']);
        $this->assertDatabaseCount('payment_reconciliation_cases', 51);
        Http::assertNothingSent();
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

    public function test_a_refused_attempt_count_cannot_dead_letter_a_payment(): void
    {
        Http::preventStrayRequests();
        config(['payment.test_adapter_enabled' => true, 'payment.expiry_inquiry_max_attempts' => 1]);
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00')]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        $this->payments->initiate($invoice, 'paymob');
        $this->travel(2)->hours();
        Payment::updating(static fn (Payment $payment): bool => ! $payment->isDirty('inquiry_attempts'));
        try {
            $this->payments->expireStalePayments($this->tenantId);
        } catch (\RuntimeException $e) {
            self::assertSame('Payment changes were not persisted.', $e->getMessage());
        }
        self::assertSame(0, (int) Payment::sole()->inquiry_attempts);
        $this->assertDatabaseCount('payment_reconciliation_cases', 0);
        Http::assertNothingSent();
    }

    public function test_a_refused_allocation_rolls_back_before_contacting_the_provider(): void
    {
        Http::preventStrayRequests();
        config(['payment.test_adapter_enabled' => true]);
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00'), $this->createOrder('15.00')]);
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        PaymentIntentOrderAllocation::creating(static fn (): bool => false);
        try {
            $this->payments->initiate($invoice, 'paymob');
            self::fail('An intent must preserve every allocation.');
        } catch (\RuntimeException $e) {
            self::assertSame('Payment allocation was not persisted.', $e->getMessage());
        }
        $this->assertDatabaseCount('payment_intents', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_one_misassigned_order_blocks_the_whole_payment_attempt(): void
    {
        Http::preventStrayRequests();
        config(['payment.test_adapter_enabled' => true]);
        $other = $this->createOrder('15.00');
        $invoice = $this->createInvoiceForOrders([$this->createOrder('20.00'), $other]);
        $other->forceFill(['user_id' => User::factory()->create(['tenant_id' => $this->tenantId])->id])->save();
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);

        try {
            $this->payments->initiate($invoice, 'paymob');
            self::fail('A buyer cannot pay for a different customer.');
        } catch (InvoicePaymentUnavailable) {
            $this->assertDatabaseCount('payment_intents', 0);
            $this->assertDatabaseCount('payments', 0);
        }
        Http::assertNothingSent();
    }
}
