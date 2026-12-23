<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Listeners\MarkInvoicePaidOnPaymentSucceeded;
use Modules\Invoice\App\Models\Invoice;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Exceptions\InvoicePaymentUnavailable;
use Modules\Payment\App\Listeners\ConfirmOrderOnPaymentSucceeded;
use Modules\Payment\App\Listeners\FailOrderOnPaymentFailed;
use Modules\Payment\App\Listeners\NotifyBuyerOfManualCaptureRejection;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Repositories\PaymentIntentRepository;
use Modules\Payment\App\Repositories\PaymentRepository;
use Modules\Payment\App\Services\PaymentDeclineRecovery;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Webhook\App\Support\WebhookEventSerializer;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout: a checkout-originated payment charges an
 * umbrella invoice covering N vendor orders and leaves `payments.order_id`
 * null. Every payment-lifecycle reaction must therefore key on
 * `Payment::affectedOrders()` (the invoice's child orders), never on the
 * single `payment->order` relation.
 */
class InvoicePaymentLifecycleTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    protected PaymentServiceInterface $paymentService;

    protected Tenant $tenant;

    protected int $tenantId;

    protected User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentService = app(PaymentServiceInterface::class);
        $this->tenant = $this->tenantInContext();
        $this->tenantId = (int) $this->tenant->id;
        // UserFactory conjures its own tenant by default; the buyer has to
        // live in the tenant under test or nothing scoped can see them.
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenantId]);
    }

    // ------------------------------------------------------------------
    // Affected-order resolution
    // ------------------------------------------------------------------

    public function test_prior_hosted_checkout_is_scoped_to_the_buyer_tenant_and_gateway_account(): void
    {
        [$invoice] = $this->createInvoiceWithOrders(['9.00']);
        $intent = PaymentIntent::create([
            'invoice_id' => $invoice->id, 'tenant_id' => $this->tenantId, 'provider' => 'paymob',
            'provider_intent_id' => '81', 'amount' => '9.00', 'currency_id' => 1, 'status' => 'succeeded',
            'metadata' => ['hosted_merchant' => 'fixture-merchant'],
        ]);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PAID);
        $payment->update(['payment_intent_id' => $intent->id]);
        $repository = app(PaymentIntentRepository::class);
        $this->assertSame('81', $repository->latestPaidHostedOrder($this->tenantId, $this->buyer->id, 'fixture-merchant'));
        $this->assertNull($repository->latestPaidHostedOrder($this->tenantId, $this->buyer->id + 1, 'fixture-merchant'));
        $this->assertNull($repository->latestPaidHostedOrder($this->tenantId + 1, $this->buyer->id, 'fixture-merchant'));
        $this->assertNull($repository->latestPaidHostedOrder($this->tenantId, $this->buyer->id, 'another-merchant'));
    }

    public function test_invoice_cannot_start_a_new_attempt_after_the_wallet_authorization_is_missing(): void
    {
        [$invoice] = $this->createInvoiceWithOrders(['8.00']);
        $invoice->orders()->firstOrFail()->forceFill(['wallet_total' => '8.00', 'external_payment_due' => '0.00'])->save();
        $action = $this->paymentService->resumeCustomerInvoicePayment($invoice->id, $this->tenantId, $this->buyer->id);
        self::assertSame('closed', $action['state']);
        self::assertSame('wallet-authorization-unavailable', $action['reason_code']);
        self::assertNull($action['redirect_url']);
        try {
            $this->paymentService->initiate($invoice);
            self::fail('Unfunded system credit must not mark the invoice paid.');
        } catch (InvoicePaymentUnavailable) {
            self::assertFalse($invoice->payments()->exists());
            self::assertFalse(PaymentIntent::query()->where('tenant_id', $this->tenantId)->where('invoice_id', $invoice->id)->exists());
        }
    }

    public function test_affected_orders_resolves_the_single_order_for_a_legacy_payment(): void
    {
        $order = $this->createOrder('40.00');
        $payment = Payment::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'invoice_id' => null,
            'amount' => '40.00',
        ]);

        $this->assertSame([$order->id], $payment->affectedOrders()->pluck('id')->all());
        $this->assertSame([$order->id], $payment->affectedOrderIds());
    }

    public function test_affected_orders_resolves_every_child_order_for_an_invoice_payment(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00', '25.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PENDING);

        $expected = collect($orders)->pluck('id')->sort()->values()->all();

        $this->assertNull($payment->order_id);
        $this->assertSame($expected, $payment->affectedOrders()->pluck('id')->sort()->values()->all());
        $this->assertSame($expected, $payment->affectedOrderIds());
        $this->assertCount(1, $invoice->fresh()->payments);
    }

    public function test_new_payment_uses_only_its_frozen_seller_allocations(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $intent = PaymentIntent::query()->create([
            'invoice_id' => $invoice->id, 'tenant_id' => $this->tenantId, 'provider' => 'paymob',
            'amount' => '45.00', 'currency_id' => $invoice->currency_id, 'status' => 'pending',
        ]);
        $intent->orderAllocations()->create([
            'tenant_id' => $this->tenantId, 'order_id' => $orders[1]->id, 'currency_id' => $invoice->currency_id,
            'external_amount' => '45.00', 'wallet_amount' => '0.00', 'gift_card_amount' => '0.00',
        ]);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PENDING);
        $payment->update(['payment_intent_id' => $intent->id, 'metadata' => ['has_order_allocations' => true], 'amount' => '45.00']);

        $this->assertSame([(int) $orders[1]->id], $payment->affectedOrderIds());
        $this->assertSame([(int) $orders[1]->id], $payment->affectedOrders()->pluck('id')->all());
    }

    // ------------------------------------------------------------------
    // (a) PaymentSucceeded → confirmOrder() per child order
    // ------------------------------------------------------------------

    public function test_payment_succeeded_for_an_invoice_payment_confirms_every_child_order(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00', '25.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PAID);

        $expectedIds = collect($orders)->pluck('id')->all();
        $confirmedIds = [];

        $orderService = Mockery::mock(OrderServiceInterface::class);
        $orderService->shouldReceive('confirmOrder')
            ->times(count($orders))
            ->with(Mockery::on(function (Order $order) use ($expectedIds, &$confirmedIds): bool {
                $confirmedIds[] = (int) $order->id;

                return in_array((int) $order->id, $expectedIds, true);
            }))
            ->andReturnUsing(fn (Order $order): Order => $order);
        $this->instance(OrderServiceInterface::class, $orderService);

        (new ConfirmOrderOnPaymentSucceeded(app()))->handle(new PaymentSucceeded($payment));

        sort($confirmedIds);
        $this->assertSame(collect($expectedIds)->sort()->values()->all(), $confirmedIds);
    }

    public function test_short_stock_on_one_child_does_not_roll_back_its_paid_sibling(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PAID);
        $orders[0]->items()->create([
            'tenant_id' => $invoice->tenant_id, 'variant_id' => 321, 'product_name' => 'Unavailable item', 'quantity' => 1,
        ]);
        $listener = app(ConfirmOrderOnPaymentSucceeded::class);
        $listener->handle(new PaymentSucceeded($payment));
        $listener->handle(new PaymentSucceeded($payment));
        $this->assertNotNull($orders[0]->fresh()->settlement_review_at);
        $this->assertSame(OrderStatus::PENDING, $orders[0]->fresh()->status);
        $this->assertNotNull($orders[1]->fresh()->settlement_completed_at);
        $this->assertSame(OrderStatus::CONFIRMED, $orders[1]->fresh()->status);
        $this->assertSame(1, $orders[1]->statusHistory()->count());
    }

    public function test_one_child_order_failing_to_confirm_does_not_block_its_siblings(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PAID);

        $orderService = Mockery::mock(OrderServiceInterface::class);
        $orderService->shouldReceive('confirmOrder')
            ->once()
            ->with(Mockery::on(fn (Order $o): bool => (int) $o->id === (int) $orders[0]->id))
            ->andThrow(new \RuntimeException('inventory unavailable'));
        $orderService->shouldReceive('confirmOrder')
            ->once()
            ->with(Mockery::on(fn (Order $o): bool => (int) $o->id === (int) $orders[1]->id))
            ->andReturnUsing(fn (Order $order): Order => $order);
        $this->instance(OrderServiceInterface::class, $orderService);

        (new ConfirmOrderOnPaymentSucceeded(app()))->handle(new PaymentSucceeded($payment));

        // Mockery's expectations (both once()) are what assert the sibling
        // was still processed after the first order threw.
        $this->addToAssertionCount(1);
    }

    public function test_mark_invoice_paid_listener_sets_invoice_paid_and_mirrors_payment_status_without_touching_order_status(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PAID);

        app(MarkInvoicePaidOnPaymentSucceeded::class)->handle(new PaymentSucceeded($payment));

        $invoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);

        foreach ($orders as $order) {
            $order = $order->fresh();
            $this->assertSame(OrderPaymentStatus::PAID, $order->payment_status);
            $this->assertNotNull($order->paid_at);
            // Order state machine is OrderService::confirmOrder()'s job —
            // the Invoice listener must never mass-confirm orders.
            $this->assertSame(OrderStatus::PENDING, $order->status);
        }

        // Idempotent: a second delivery is a no-op.
        $paidAt = $invoice->paid_at;
        app(MarkInvoicePaidOnPaymentSucceeded::class)->handle(new PaymentSucceeded($payment->fresh()));
        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
        $this->assertEquals($paidAt, $invoice->fresh()->paid_at);
    }

    // ------------------------------------------------------------------
    // (b) PaymentFailed → failOrder() per child order
    // ------------------------------------------------------------------

    public function test_payment_failed_for_an_invoice_payment_fails_every_child_order(): void
    {
        config(['payment.decline_retry_window_hours' => 24]);
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00', '25.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::FAILED);

        $expectedIds = collect($orders)->pluck('id')->all();
        $failedIds = [];

        $orderService = Mockery::mock(OrderServiceInterface::class);
        $orderService->shouldReceive('failOrder')
            ->times(count($orders))
            ->with(
                Mockery::on(function (Order $order) use ($expectedIds, &$failedIds): bool {
                    $failedIds[] = (int) $order->id;

                    return in_array((int) $order->id, $expectedIds, true);
                }),
                'Webhook reported payment failed.',
            )
            ->andReturnUsing(fn (Order $order): Order => $order);
        $this->instance(OrderServiceInterface::class, $orderService);

        (new FailOrderOnPaymentFailed(app()))->handle(new PaymentFailed($payment, 'Webhook reported payment failed.'));
        $this->assertSame([], $failedIds);
        $this->travel(24)->hours();
        app(PaymentDeclineRecovery::class)->runForPayment($payment, 'Webhook reported payment failed.');

        sort($failedIds);
        $this->assertSame(collect($expectedIds)->sort()->values()->all(), $failedIds);
    }

    // ------------------------------------------------------------------
    // Payment-status mirror over all affected orders
    // ------------------------------------------------------------------

    public function test_approving_a_manual_invoice_payment_marks_every_child_order_paid(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);

        Event::fake([PaymentSucceeded::class]);

        $result = $this->paymentService->approveManualCapture($payment->id, TenantAdmin::class, 1);

        $this->assertSame(PaymentStatus::PAID, $result->status);
        foreach ($orders as $order) {
            $order = $order->fresh();
            $this->assertSame(OrderPaymentStatus::PAID, $order->payment_status);
            $this->assertNotNull($order->paid_at);
        }

        Event::assertDispatched(PaymentSucceeded::class);
    }

    public function test_rejecting_a_manual_invoice_payment_reverts_every_child_order_and_eager_loads_invoice(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        foreach ($orders as $order) {
            $order->forceFill(['payment_status' => OrderPaymentStatus::PENDING_APPROVAL->value])->save();
        }
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::PENDING_APPROVAL, 'proofs/receipt.jpg');

        Event::fake([ManualCaptureRejected::class]);

        $this->paymentService->rejectManualCapture($payment->id, 'Unclear receipt', TenantAdmin::class, 1);

        foreach ($orders as $order) {
            $this->assertSame(OrderPaymentStatus::AWAITING_CONFIRMATION, $order->fresh()->payment_status);
        }

        Event::assertDispatched(function (ManualCaptureRejected $event) use ($invoice): bool {
            return $event->payment->relationLoaded('invoice')
                && $event->payment->relationLoaded('order')
                && $event->payment->invoice instanceof Invoice
                && (int) $event->payment->invoice->id === (int) $invoice->id
                && $event->payment->order === null;
        });
    }

    public function test_rejection_listener_notifies_the_invoice_buyer_referencing_the_invoice_number(): void
    {
        [$invoice] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::PENDING_APPROVAL, 'proofs/receipt.jpg');

        // Simulate a queued SerializesModels restore with no relations.
        $restored = Payment::query()->findOrFail($payment->id);

        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('sendToUser')
            ->once()
            ->withArgs(function ($notifiedUser, $title, $message, $channels, $data) use ($invoice, $payment): bool {
                return (int) $notifiedUser->id === (int) $this->buyer->id
                    && $channels === ['database']
                    && $data['order_id'] === null
                    && (int) $data['invoice_id'] === (int) $invoice->id
                    && (int) $data['payment_id'] === (int) $payment->id
                    && (int) $data['tenant_id'] === $this->tenantId
                    && str_contains($message, $invoice->invoice_number)
                    && str_contains($message, 'Unclear receipt');
            });

        (new NotifyBuyerOfManualCaptureRejection($notifications))
            ->handle(new ManualCaptureRejected($restored, 'Unclear receipt'));
    }

    // ------------------------------------------------------------------
    // (c) Buyer ownership through the invoice
    // ------------------------------------------------------------------

    public function test_buyer_can_find_an_invoice_level_payment_by_id(): void
    {
        [$invoice] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::AWAITING_CONFIRMATION);

        $repository = app(PaymentRepository::class);

        $found = $repository->findByIdForUser($payment->id, (int) $this->buyer->id);
        $this->assertSame((int) $payment->id, (int) $found->id);

        $listed = $repository->listForUser($this->tenantId, (int) $this->buyer->id);
        $this->assertSame(1, $listed->total());

        $viaService = $this->paymentService->getPaymentForUser($payment->id, (int) $this->buyer->id);
        $this->assertSame((int) $payment->id, (int) $viaService->id);
    }

    public function test_another_buyer_cannot_find_an_invoice_level_payment(): void
    {
        [$invoice] = $this->createInvoiceWithOrders(['30.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::AWAITING_CONFIRMATION);
        $stranger = User::factory()->create();

        $this->assertSame(0, app(PaymentRepository::class)->listForUser($this->tenantId, (int) $stranger->id)->total());

        $this->expectException(ModelNotFoundException::class);
        app(PaymentRepository::class)->findByIdForUser($payment->id, (int) $stranger->id);
    }

    public function test_user_id_filter_matches_invoice_level_payments(): void
    {
        [$invoice] = $this->createInvoiceWithOrders(['30.00']);
        $this->createInvoicePayment($invoice, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);

        $legacyOrder = $this->createOrder('10.00');
        Payment::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $legacyOrder->id,
            'invoice_id' => null,
            'amount' => '10.00',
        ]);

        $listed = app(PaymentRepository::class)->list($this->tenantId, ['userId' => (int) $this->buyer->id]);

        $this->assertSame(2, $listed->total());
    }

    // ------------------------------------------------------------------
    // Webhook payload
    // ------------------------------------------------------------------

    public function test_webhook_payload_for_an_invoice_payment_carries_null_order_id_invoice_id_and_all_order_ids(): void
    {
        [$invoice, $orders] = $this->createInvoiceWithOrders(['30.00', '45.00']);
        $payment = $this->createInvoicePayment($invoice, PaymentGatewayProvider::PAYMOB, PaymentStatus::PAID);

        $data = (new WebhookEventSerializer)->serialize(new PaymentSucceeded($payment->fresh()))[0]['data'];

        $this->assertNull($data['order_id']);
        $this->assertSame((int) $invoice->id, $data['invoice_id']);
        $this->assertSame(collect($orders)->pluck('id')->sort()->values()->all(), $data['order_ids']);
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    protected function createOrder(string $grandTotal): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $this->buyer->id,
            'grand_total' => $grandTotal,
            'subtotal' => $grandTotal,
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'status' => OrderStatus::PENDING->value,
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ]);
    }

    /**
     * Builds an ISSUED umbrella invoice over N pending child orders — what
     * CheckoutService::checkout() produces for an N-vendor cart.
     *
     * @param  list<string>  $grandTotals
     * @return array{0: Invoice, 1: list<Order>}
     */
    protected function createInvoiceWithOrders(array $grandTotals): array
    {
        $orders = array_map(fn (string $total): Order => $this->createOrder($total), $grandTotals);
        $grandTotal = array_reduce($grandTotals, static fn (string $c, string $t): string => bcadd($c, $t, 2), '0.00');

        $invoice = Invoice::create([
            'tenant_id' => $this->tenantId,
            'invoice_number' => 'INV-TEST-'.uniqid(),
            'series' => 'standard',
            'user_id' => $this->buyer->id,
            'idempotency_key' => 'idem-test-'.uniqid(),
            'currency_id' => 1,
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

        return [$invoice->fresh(), $orders];
    }

    protected function createInvoicePayment(
        Invoice $invoice,
        PaymentGatewayProvider $provider,
        PaymentStatus $status,
        ?string $proofPath = null,
    ): Payment {
        return Payment::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'provider' => $provider,
            'amount' => (string) $invoice->grand_total,
            'currency_id' => $invoice->currency_id,
            'status' => $status,
            'paid_at' => $status === PaymentStatus::PAID ? now() : null,
            'proof_path' => $proofPath,
        ]);
    }
}
