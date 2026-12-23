<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundEvent;
use Modules\Refund\App\Models\RefundStatusHistory;
use Modules\Refund\App\Services\RefundService;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

/**
 * The trusted TEST-ADAPTER REFUND CONFIRMATION seam.
 *
 * TestPaymobGateway::refund() returns a deterministic CJTEST-REFUND-
 * reference and correctly leaves the refund PENDING awaiting trusted
 * confirmation; TestPaymobGateway::verifyWebhookSignature() stays false so
 * no raw webhook can ever finish it. These tests prove the supported public
 * development route finishes such legs ONLY by feeding a durable
 * payment_events row through the existing shared pipeline
 * (processWebhookEvent → routeRefundWebhook → RefundService
 * markSucceeded/markFailed) — never by creating money, refunds, headroom or
 * assigning statuses directly.
 */
final class TestRefundConfirmationTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.test_adapter_enabled' => true]);
        Http::preventStrayRequests();
        // The capture leg's order-confirmation listener stays out of scope
        // here; the refund pipeline under test runs for real.
        Event::fake([PaymentSucceeded::class]);
        $this->tenant = $this->tenantInContext();
        // Signup origin deliberately differs from the current store.
        $this->buyer = User::factory()->create();
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    /** @return array{Order, OrderItem} */
    private function makeOrder(string $grandTotal): array
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->buyer->id,
            'grand_total' => $grandTotal,
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenant->id,
            'product_id' => 1,
            'quantity' => 1,
            'tax_amount' => '0.00',
            'line_total' => $grandTotal,
            'refunded_amount' => '0.00',
            'refunded_qty' => 0,
        ]);

        return [$order, $item];
    }

    /**
     * Same-purchase journey up to the seam, all through supported paths:
     * two sibling orders on one umbrella invoice → test-adapter capture via
     * the public simulate route → one dispatched CJTEST-REFUND- leg per
     * child order via the real RefundService.
     *
     * @return array{Payment, Order, OrderItem, Order, OrderItem, Refund, Refund}
     */
    private function capturedCheckoutWithTwoDispatchedLegs(): array
    {
        $this->actWithinTenant($this->tenant);
        [$orderA, $itemA] = $this->makeOrder('60.00');
        [$orderB, $itemB] = $this->makeOrder('40.00');

        $invoice = Invoice::create([
            'tenant_id' => $this->tenant->id,
            'invoice_number' => 'INV-TEST-'.Str::uuid(),
            'series' => 'standard',
            'user_id' => $this->buyer->id,
            'idempotency_key' => (string) Str::uuid(),
            'currency_id' => $orderA->currency_id,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => '100.00',
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED,
            'issued_at' => now(),
        ]);
        $orderA->update(['invoice_id' => $invoice->id]);
        $orderB->update(['invoice_id' => $invoice->id]);

        $result = app(PaymentServiceInterface::class)->initiate($invoice, 'paymob');
        self::assertTrue($result->isTest);
        $payment = Payment::findOrFail($result->paymentId);

        $this->actingAsStorefront()->postJson('/api/user/v1/payments/'.$payment->id.'/simulate', [
            'event_id' => (string) Str::uuid(),
            'outcome' => 'succeeded',
        ])->assertOk();
        self::assertSame('paid', $payment->fresh()->status->value);

        // HTTP requests reset the process-local tenant context afterwards;
        // the service-level refund initiation below needs it restored
        // (BaseRepository writes fail closed without a resolved tenant).
        $this->actWithinTenant($this->tenant);

        $refunds = app(RefundServiceInterface::class);
        $admin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $legA = $refunds->initiate($orderA, [['order_item_id' => (int) $itemA->id, 'quantity' => 1]], '60.00', $admin)[0]->fresh();
        $legB = $refunds->initiate($orderB, [['order_item_id' => (int) $itemB->id, 'quantity' => 1]], '40.00', $admin)[0]->fresh();

        self::assertSame(RefundStatus::PENDING, $legA->status);
        self::assertSame(RefundStatus::PENDING, $legB->status);
        self::assertStringStartsWith('CJTEST-REFUND-', (string) $legA->provider_refund_id);
        self::assertStringStartsWith('CJTEST-REFUND-', (string) $legB->provider_refund_id);
        self::assertNotSame($legA->provider_refund_id, $legB->provider_refund_id);

        return [$payment, $orderA, $itemA, $orderB, $itemB, $legA, $legB];
    }

    private function actingAsStorefront(?User $buyer = null): self
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);

        return $this->actingAs($buyer ?? $this->buyer, 'user-api');
    }

    private function confirmUri(Payment|int $payment, int $refundId): string
    {
        $paymentId = $payment instanceof Payment ? $payment->id : $payment;

        return "/api/user/v1/payments/{$paymentId}/refunds/{$refundId}/refund-simulate";
    }

    // ------------------------------------------------------------------
    // Tests
    // ------------------------------------------------------------------

    public function test_confirmation_over_the_public_route_finishes_dispatched_legs_and_updates_the_whole_ledger(): void
    {
        [$payment, $orderA, , $orderB, , $legA, $legB] = $this->capturedCheckoutWithTwoDispatchedLegs();

        // Sibling legs share one invoice payment; leg A's event identity must
        // confirm ONLY leg A. A reused uuid is scoped per refund, so it can
        // never confirm or suppress its sibling.
        $legAEvent = (string) Str::uuid();

        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => $legAEvent,
            'outcome' => 'succeeded',
        ])->assertOk()->assertJsonPath('data.is_test', true)
            ->assertJsonPath('statusCode', 200)
            ->assertJsonPath('data.payment_id', (int) $payment->id)
            ->assertJsonPath('data.refund_id', (int) $legA->id)
            ->assertJsonPath('data.order_id', (int) $orderA->id)
            ->assertJsonPath('data.status', RefundStatus::SUCCEEDED->value)
            ->assertJsonPath('data.amount', '60.00');

        self::assertSame(RefundStatus::SUCCEEDED, $legA->fresh()->status);
        self::assertNotNull($legA->fresh()->settled_at);

        // History + ledger events written by the shared markSucceeded path.
        self::assertTrue(
            RefundStatusHistory::where('refund_id', $legA->id)
                ->where('to_status', RefundStatus::SUCCEEDED->value)->exists()
        );
        self::assertTrue(RefundEvent::where('refund_id', $legA->id)->where('event_type', 'refund.succeeded')->exists());

        // The seam wrote a durable event and the shared pipeline processed it.
        $event = PaymentEvent::where('event_type', 'test.refund.succeeded')->where('provider_event_id', $legAEvent)->first();
        self::assertNotNull($event);
        self::assertSame(1, (int) $event->processed);
        self::assertNotNull($event->processed_at);
        self::assertSame('CJTEST-REFUND-', substr((string) $event->payload['provider_refund_id'], 0, 14));

        // Sibling-aware derived caches, recomputed from the ledger only.
        $partial = $payment->fresh();
        self::assertSame('partial_refund', $partial->status->value);
        self::assertSame('60.00', (string) $partial->refunded_amount);
        self::assertSame('refunded', $orderA->fresh()->payment_status->value);
        self::assertSame('60.00', (string) $orderA->fresh()->refunded_total);
        self::assertSame('paid', $orderB->fresh()->payment_status->value);
        self::assertSame('0.00', (string) $orderB->fresh()->refunded_total);
        self::assertSame(RefundStatus::PENDING, $legB->fresh()->status);

        // The sibling leg confirms with its own identity — even when the
        // SAME event uuid is reused, the refund-scoped key isolates the legs.
        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legB->id), [
            'event_id' => $legAEvent,
            'outcome' => 'succeeded',
        ])->assertOk()->assertJsonPath('data.refund_id', (int) $legB->id);

        $final = $payment->fresh();
        self::assertSame('refunded', $final->status->value);
        self::assertSame('100.00', (string) $final->refunded_amount);
        self::assertSame(RefundStatus::SUCCEEDED, $legB->fresh()->status);
        self::assertSame('refunded', $orderB->fresh()->payment_status->value);
        self::assertSame(2, PaymentEvent::where('event_type', 'test.refund.succeeded')->count());
        self::assertSame(2, RefundEvent::where('event_type', 'refund.succeeded')->count());

        Http::assertNothingSent();
    }

    public function test_same_event_replay_is_idempotent_and_records_exactly_one_event(): void
    {
        [$payment, , , , , $legA] = $this->capturedCheckoutWithTwoDispatchedLegs();
        $eventId = (string) Str::uuid();

        $first = $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => $eventId, 'outcome' => 'succeeded',
        ])->assertOk();
        $replay = $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => $eventId, 'outcome' => 'succeeded',
        ])->assertOk();

        self::assertSame($first->json('data.status'), $replay->json('data.status'));
        self::assertSame(RefundStatus::SUCCEEDED, $legA->fresh()->status);
        self::assertSame(1, PaymentEvent::where('event_type', 'like', 'test.refund.%')->count());
        self::assertSame(1, RefundStatusHistory::where('refund_id', $legA->id)
            ->where('to_status', RefundStatus::SUCCEEDED->value)->count());
        self::assertSame(1, RefundEvent::where('refund_id', $legA->id)->where('event_type', 'refund.succeeded')->count());

        Http::assertNothingSent();
    }

    public function test_same_event_with_a_different_outcome_conflicts_without_touching_the_leg(): void
    {
        [$payment, $orderA, , , , $legA] = $this->capturedCheckoutWithTwoDispatchedLegs();
        $eventId = (string) Str::uuid();

        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => $eventId, 'outcome' => 'succeeded',
        ])->assertOk();

        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => $eventId, 'outcome' => 'failed',
        ])->assertStatus(409);

        self::assertSame(RefundStatus::SUCCEEDED, $legA->fresh()->status);
        self::assertNull($legA->fresh()->failure_reason);
        self::assertSame('refunded', $orderA->fresh()->payment_status->value);
        self::assertSame(1, PaymentEvent::where('event_type', 'like', 'test.refund.%')->count());

        Http::assertNothingSent();
    }

    public function test_failed_outcome_keeps_payment_captured_releases_headroom_and_allows_a_fresh_leg(): void
    {
        [$payment, $orderA, $itemA, , , $legA, $legB] = $this->capturedCheckoutWithTwoDispatchedLegs();

        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'failed',
        ])->assertOk()->assertJsonPath('data.status', RefundStatus::FAILED->value);

        $failed = $legA->fresh();
        self::assertSame(RefundStatus::FAILED, $failed->status);
        self::assertSame(__('payment::app.test.refund-failure-reason'), $failed->failure_reason);
        self::assertTrue(RefundEvent::where('refund_id', $legA->id)->where('event_type', 'refund.failed')->exists());

        // The refund pipeline never degrades the captured payment: the
        // refund.* routing skipped Payment's own failed transition.
        self::assertSame('paid', $payment->fresh()->status->value);
        self::assertSame('paid', $orderA->fresh()->payment_status->value);
        self::assertSame('0.00', (string) $payment->fresh()->refunded_amount);
        self::assertSame(RefundStatus::PENDING, $legB->fresh()->status);
        self::assertSame('40.00', (string) $legB->fresh()->amount);
        // A failed callback alone does not release refund headroom. Only
        // verified non-execution permits the same funds to be refunded again.
        $this->actWithinTenant($this->tenant);
        $refunds = app(RefundService::class);
        self::assertSame('0.00', $refunds->availableHeadroom($payment->fresh()));
        $refunds->recordVerifiedNonExecution($failed, $failed->provider_refund_id);
        self::assertNotNull($failed->fresh()->verified_non_execution_at);
        self::assertSame('60.00', $refunds->availableHeadroom($payment->fresh()));

        // Retried money keeps business rules: the failed leg is not
        // reusable as another confirmation, but a fresh leg dispatches and
        // confirms on its own CJTEST-REFUND- identity.
        $admin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $retry = app(RefundServiceInterface::class)
            ->initiate($orderA, [['order_item_id' => (int) $itemA->id, 'quantity' => 1]], '60.00', $admin)[0]->fresh();
        self::assertSame(RefundStatus::PENDING, $retry->status);
        self::assertStringStartsWith('CJTEST-REFUND-', (string) $retry->provider_refund_id);

        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertNotFound();
        self::assertSame(RefundStatus::FAILED, $legA->fresh()->status);

        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $retry->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertOk()->assertJsonPath('data.status', RefundStatus::SUCCEEDED->value);
        self::assertSame('60.00', (string) $payment->fresh()->refunded_amount);
        self::assertSame('partial_refund', $payment->fresh()->status->value);

        Http::assertNothingSent();
    }

    public function test_route_requires_authentication_and_well_formed_payload(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($this->confirmUri(1, 1), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertUnauthorized();

        [$payment, , , , , $legA] = $this->capturedCheckoutWithTwoDispatchedLegs();

        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [])
            ->assertUnprocessable()->assertJsonPath('statusCode', 422);
        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => 'not-a-uuid', 'outcome' => 'succeeded',
        ])->assertUnprocessable()->assertJsonPath('statusCode', 422);
        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'chaos',
        ])->assertUnprocessable()->assertJsonPath('statusCode', 422);

        self::assertSame(0, PaymentEvent::where('event_type', 'like', 'test.refund.%')->count());
        self::assertSame(RefundStatus::PENDING, $legA->fresh()->status);
    }

    public function test_foreign_tenant_buyer_refund_or_payment_is_404(): void
    {
        [$payment, , , , , $legA] = $this->capturedCheckoutWithTwoDispatchedLegs();

        // Another storefront cannot resolve the buyer's payment at all.
        $otherTenant = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $otherTenant->id)
            ->actingAs($this->buyer, 'user-api')
            ->postJson($this->confirmUri($payment, (int) $legA->id), [
                'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
            ])->assertNotFound();

        // Another buyer in the right storefront is not the owner.
        $this->actingAsStorefront(User::factory()->create())
            ->postJson($this->confirmUri($payment, (int) $legA->id), [
                'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
            ])->assertNotFound();

        // Unknown refund identity on an owned payment.
        $this->actingAsStorefront()
            ->postJson($this->confirmUri($payment, 999999), [
                'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
            ])->assertNotFound();

        // Cross-payment refund identity: the leg belongs to THIS payment; a
        // different payment id can never confirm it (second attempt opened
        // but never captured).
        $this->actWithinTenant($this->tenant);
        [$orderC] = $this->makeOrder('10.00');
        $invoiceC = Invoice::create([
            'tenant_id' => $this->tenant->id,
            'invoice_number' => 'INV-TEST-'.Str::uuid(),
            'series' => 'standard',
            'user_id' => $this->buyer->id,
            'idempotency_key' => (string) Str::uuid(),
            'currency_id' => $orderC->currency_id,
            'subtotal' => '10.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => '10.00',
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED,
            'issued_at' => now(),
        ]);
        $orderC->update(['invoice_id' => $invoiceC->id]);
        $paymentC = Payment::findOrFail(app(PaymentServiceInterface::class)->initiate($invoiceC, 'paymob')->paymentId);

        $this->actingAsStorefront()
            ->postJson($this->confirmUri($paymentC, (int) $legA->id), [
                'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
            ])->assertNotFound();

        self::assertSame(RefundStatus::PENDING, $legA->fresh()->status);
        self::assertSame(0, PaymentEvent::where('event_type', 'like', 'test.refund.%')->count());

        Http::assertNothingSent();
    }

    public function test_mismatched_stored_capture_identity_cannot_confirm_an_existing_test_refund(): void
    {
        [$payment, , , , , $leg] = $this->capturedCheckoutWithTwoDispatchedLegs();

        foreach (['real-provider-capture', 'CJTEST-TXN-another-payment'] as $transaction) {
            $this->actWithinTenant($this->tenant);
            $payment->update(['provider_transaction_id' => $transaction]);
            $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $leg->id), [
                'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
            ])->assertNotFound();
            self::assertSame(RefundStatus::PENDING, $leg->fresh()->status);
            $this->actWithinTenant($this->tenant);
            self::assertSame(0, PaymentEvent::where('event_type', 'like', 'test.refund.%')->count());
        }

        Http::assertNothingSent();
    }

    public function test_real_payment_or_real_gateway_refund_identity_is_inert(): void
    {
        [$payment, , , , , $legA] = $this->capturedCheckoutWithTwoDispatchedLegs();

        // A capture whose test provenance was later stripped is no longer a
        // test attempt — the seam must never finish real money.
        $payment->update(['metadata' => null]);
        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertNotFound();
        self::assertSame(RefundStatus::PENDING, $legA->fresh()->status);

        // Even on an authentic test payment, a leg dispatched with a REAL
        // gateway reference belongs to the real webhook pipeline, never here.
        $payment->update(['metadata' => ['is_test' => true, 'redirect_url' => null]]);
        $legA->update(['provider_refund_id' => 'prov-ref-real-1']);
        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertNotFound();
        self::assertSame(RefundStatus::PENDING, $legA->fresh()->status);

        Http::assertNothingSent();
    }

    public function test_seam_is_inert_when_disabled_or_in_production(): void
    {
        [$payment, , , , , $legA] = $this->capturedCheckoutWithTwoDispatchedLegs();

        config(['payment.test_adapter_enabled' => false]);
        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertNotFound();
        self::assertSame(RefundStatus::PENDING, $legA->fresh()->status);

        config(['payment.test_adapter_enabled' => true]);
        $this->app->instance('env', 'production');
        $this->actingAsStorefront()->postJson($this->confirmUri($payment, (int) $legA->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertNotFound();
        self::assertSame(RefundStatus::PENDING, $legA->fresh()->status);
        self::assertSame(0, PaymentEvent::where('event_type', 'like', 'test.refund.%')->count());

        Http::assertNothingSent();
    }

    public function test_manual_or_undispatched_refund_leg_is_not_confirmable(): void
    {
        // A real COD payment (no test adapter involvement anywhere).
        [$codOrder, $codItem] = $this->makeOrder('50.00');
        $codPayment = Payment::factory()->create([
            'tenant_id' => $this->tenant->id,
            'order_id' => $codOrder->id,
            'provider' => PaymentGatewayProvider::COD,
            'amount' => '50.00',
            'currency_id' => $codOrder->currency_id,
            'status' => PaymentStatus::PAID,
            'provider_transaction_id' => 'cod-txn-'.uniqid(),
            'paid_at' => now(),
            'refunded_amount' => '0.00',
        ]);

        $admin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $manualLeg = app(RefundServiceInterface::class)
            ->initiate($codOrder, [['order_item_id' => (int) $codItem->id, 'quantity' => 1]], '50.00', $admin)[0]->fresh();
        self::assertSame(RefundStatus::MANUAL_PENDING, $manualLeg->status);
        self::assertNull($manualLeg->provider_refund_id);

        $this->actingAsStorefront()->postJson($this->confirmUri($codPayment, (int) $manualLeg->id), [
            'event_id' => (string) Str::uuid(), 'outcome' => 'succeeded',
        ])->assertNotFound();

        self::assertSame(RefundStatus::MANUAL_PENDING, $manualLeg->fresh()->status);
        self::assertSame(0, PaymentEvent::where('event_type', 'like', 'test.refund.%')->count());

        Http::assertNothingSent();
    }
}
