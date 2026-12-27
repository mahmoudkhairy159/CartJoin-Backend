<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Jobs\ProcessPaymentWebhookJob;
use Modules\Payment\App\Jobs\RetryFailedPaymentWebhooksJob;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Models\PaymentReconciliationCase;
use Modules\Payment\App\Reconciliation\ProviderBinding;
use Modules\Payment\App\Reconciliation\ReconciliationEventType;
use Modules\Payment\App\Services\PaymentReconciliationCheck;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

class WebhookProcessingTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    protected const HMAC_SECRET = 'test-hmac-secret';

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

    public function test_invalid_signature_is_rejected_and_writes_nothing(): void
    {
        $order = $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();

        // Signed with the wrong secret — the tenant's configured secret differs.
        $accepted = $this->paymentService->handleWebhook(
            'paymob',
            $this->webhookRequest($payload, 'not-the-right-secret'),
        );

        $this->assertFalse($accepted);
        $this->assertEquals(0, PaymentEvent::count());
        $this->assertEquals(
            PaymentStatus::PENDING,
            Payment::where('order_id', $order->id)->first()->status,
        );
    }

    public function test_missing_signature_is_rejected(): void
    {
        $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();

        $accepted = $this->paymentService->handleWebhook(
            'paymob',
            $this->webhookRequest($payload, null),
        );

        $this->assertFalse($accepted);
        $this->assertEquals(0, PaymentEvent::count());
    }

    /**
     * The secret is per tenant, so a signature valid for tenant A must not
     * authorise an event against tenant B's payment.
     */
    public function test_signature_is_verified_against_the_owning_tenants_secret(): void
    {
        $this->createOrderWithPaymobPayment('100.00');

        $otherTenant = Tenant::factory()->create();
        PaymentGateway::factory()->paymob(['hmac_secret' => 'other-tenant-secret'])->create([
            'tenant_id' => $otherTenant->id,
            'is_active' => true,
        ]);

        $payload = $this->validPaymobSuccessPayload();

        $accepted = $this->paymentService->handleWebhook(
            'paymob',
            $this->webhookRequest($payload, 'other-tenant-secret'),
        );

        $this->assertFalse($accepted);
        $this->assertEquals(0, PaymentEvent::count());
    }

    public function test_orphan_webhook_event_is_quarantined_with_null_tenant(): void
    {
        $payload = $this->validPaymobSuccessPayload();
        $payload['obj']['id'] = '999999';
        $payload['obj']['order']['id'] = '999999';

        $accepted = $this->paymentService->handleWebhook(
            'paymob',
            $this->webhookRequest($payload, self::HMAC_SECRET),
        );

        // Accepted so the provider stops retrying, but inert.
        $this->assertTrue($accepted);

        $event = PaymentEvent::first();
        $this->assertNotNull($event);
        $this->assertFalse((bool) $event->processed);
        $this->assertNull($event->tenant_id);
        $this->assertSame('999999', $event->payload['obj']['order']['id']);
        $this->assertArrayNotHasKey('hmac', $event->payload);
        $this->assertStringNotContainsString(self::HMAC_SECRET, json_encode($event->payload, JSON_THROW_ON_ERROR));
    }

    public function test_repeated_unmatched_delivery_acknowledges_the_existing_quarantine_without_dispatch(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $payload = $this->validPaymobSuccessPayload();
        $handle = fn (): bool => $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, null));
        self::assertTrue($handle());
        $first = PaymentEvent::sole();
        self::assertTrue($handle());
        $only = PaymentEvent::sole();
        self::assertSame($first->id, $only->id);
        self::assertNull($only->tenant_id);
        self::assertFalse((bool) $only->processed);
        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
    }

    public function test_receipt_integrity_failure_is_not_acknowledged_as_a_duplicate(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        PaymentEvent::creating(static function (PaymentEvent $event): void {
            $event->event_type = null;
        });
        try {
            $this->paymentService->handleWebhook('paymob', $this->webhookRequest($this->validPaymobSuccessPayload(), null));
        } catch (QueryException) {
            self::assertSame(0, PaymentEvent::count());
            Queue::assertNotPushed(ProcessPaymentWebhookJob::class);

            return;
        }
        self::fail('An event with no stored receipt was acknowledged.');
    }

    public function test_matching_a_previously_unverified_orphan_cannot_approve_a_payment(): void
    {
        Http::preventStrayRequests();
        $payload = $this->validPaymobSuccessPayload();
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, null)));
        $orphan = PaymentEvent::sole();
        $this->createOrderWithPaymobPayment('100.00');
        $replay = $this->paymentService->replayUnmatchedEvent($orphan->id, $this->tenantId);
        $this->assertFalse($replay['dispatched']);
        $this->assertNull($orphan->fresh()->tenant_id);
        $this->assertSame(PaymentStatus::PENDING, Payment::sole()->status);
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        $this->assertSame(PaymentStatus::PAID, Payment::sole()->status);
    }

    public function test_only_the_payment_review_route_accepts_unmatched_payment_events(): void
    {
        Http::preventStrayRequests();
        $this->paymentService->handleWebhook('paymob', $this->webhookRequest($this->validPaymobSuccessPayload(), null));
        $event = PaymentEvent::sole();
        $this->createOrderWithPaymobPayment('100.00');
        $role = TenantRole::create(['tenant_id' => $this->tenantId, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $this->tenantId, 'role_id' => $role->id]), 'tenant-api');
        $path = "unmatched-events/{$event->id}/replay";
        $this->postJson('/api/tenant/v1/payment-reconciliation/'.$path)
            ->assertAccepted()->assertJsonPath('data.dispatched', false);
        $this->postJson('/api/tenant/v1/refund-reconciliation/'.$path)->assertNotFound();
        $this->assertSame(PaymentStatus::PENDING, Payment::sole()->status);
    }

    public function test_retention_selects_only_old_unmatched_events(): void
    {
        $base = ['provider' => 'paymob', 'event_type' => 'payment.succeeded', 'payload' => [], 'processed' => 0];
        $old = PaymentEvent::create($base + ['idempotency_key' => 'orphan:paymob:1', 'created_at' => now()->subDays(8)]);
        PaymentEvent::create($base + ['idempotency_key' => 'orphan:paymob:2', 'created_at' => now()]);
        PaymentEvent::create($base + ['idempotency_key' => '1:paymob:3', 'tenant_id' => 1, 'created_at' => now()->subDays(8)]);
        $this->assertSame([$old->id], (new PaymentEvent)->prunable()->pluck('id')->all());
    }

    public function test_recovery_does_not_choose_one_of_two_payments_for_the_same_intent(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $order = $this->createOrderWithPaymobPayment('100.00');
        $invoice = Invoice::create([
            'tenant_id' => $this->tenantId, 'user_id' => $order->user_id, 'currency_id' => $order->currency_id,
            'series' => 'standard', 'invoice_number' => 'INV-DUP', 'idempotency_key' => 'invoice-dup',
            'subtotal' => '100.00', 'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00',
            'grand_total' => '100.00', 'tax_rate' => '0.00', 'status' => InvoiceStatus::ISSUED, 'issued_at' => now(),
        ]);
        $intent = PaymentIntent::create([
            'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id, 'currency_id' => $order->currency_id,
            'amount' => '100.00', 'provider' => 'paymob', 'provider_intent_id' => '1',
            'status' => PaymentIntentStatus::PROCESSING, 'metadata' => ['requires_reconciliation' => true],
        ]);
        $payment = Payment::sole();
        $payment->update(['payment_intent_id' => $intent->id, 'invoice_id' => $invoice->id, 'order_id' => null]);
        $second = $payment->replicate();
        $second->provider_transaction_id = 'txn-alternative';
        $second->save();
        $payload = $this->validPaymobSuccessPayload();
        $payload['obj']['id'] = 'txn-unknown';

        $this->assertNull($this->paymentService->resolvePaymentFromNormalizedWebhook('paymob', ['provider_intent_id' => '1']));
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
        $this->assertNull(PaymentEvent::sole()->tenant_id);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $second->fresh()->status);
    }

    public function test_replayed_webhook_event_is_idempotent_noop(): void
    {
        $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();

        $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET));
        $accepted = $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET));

        // A replay is a successful no-op, not a rejection.
        $this->assertTrue($accepted);
        $this->assertEquals(1, PaymentEvent::where('idempotency_key', $this->expectedIdempotencyKey())->count());
    }

    public function test_verified_out_of_order_delivery_and_duplicate_jobs_do_not_regress_a_capture(): void
    {
        Event::fake([PaymentFailed::class, PaymentSucceeded::class]);
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $this->createOrderWithPaymobPayment('100.00');
        $payment = Payment::sole();
        $payload = $this->validPaymobSuccessPayload();
        foreach ([false, true, false, true] as $success) {
            $payload['obj']['success'] = $success;
            $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        }
        $this->assertDatabaseCount('payment_events', 2);
        $jobs = Queue::pushed(ProcessPaymentWebhookJob::class)->reverse();
        $this->assertCount(2, $jobs);
        foreach ($jobs as $job) {
            $job->handle($this->paymentService);
            $job->handle($this->paymentService);
        }
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(2, PaymentEvent::where('processed', 1)->count());
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
        Event::assertNotDispatched(PaymentFailed::class);
    }

    public function test_verified_webhook_survives_lost_dispatch_and_late_job_delivery(): void
    {
        Http::preventStrayRequests();
        Event::fake([PaymentSucceeded::class]);
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();
        $payload['obj']['source_data'] = ['pan' => 'synthetic-pan', 'token' => 'synthetic-token'];
        $payload['obj']['billing_data'] = ['email' => 'buyer@example.test'];
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        $this->assertSame(PaymentStatus::PENDING, Payment::sole()->status);
        $this->travel(11)->minutes();
        (new RetryFailedPaymentWebhooksJob($this->tenantId))->handle($this->paymentService);
        (new RetryFailedPaymentWebhooksJob($this->tenantId))->handle($this->paymentService);
        $jobs = Queue::pushed(ProcessPaymentWebhookJob::class);
        self::assertCount(2, $jobs);
        $jobs->last()->handle($this->paymentService);
        $this->assertSame(PaymentStatus::PAID, Payment::sole()->status);
        $event = PaymentEvent::sole();
        $this->assertTrue((bool) $event->processed);
        $this->assertArrayNotHasKey('source_data', $event->payload['obj']);
        $this->assertArrayNotHasKey('billing_data', $event->payload['obj']);
        $jobs->first()->handle($this->paymentService);
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
        Http::assertNothingSent();
    }

    public function test_distinct_decline_and_void_callbacks_do_not_cancel_or_notify_twice(): void
    {
        Event::fake([PaymentFailed::class]);
        $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();
        $payload['obj']['success'] = false;
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        $payload['obj']['is_voided'] = true;
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        $this->assertSame(PaymentStatus::FAILED, Payment::sole()->status);
        $this->assertSame(2, PaymentEvent::where('processed', 1)->count());
        Event::assertDispatchedTimes(PaymentFailed::class, 1);
    }

    public static function originalProviderBinding(): array
    {
        return ['original merchant recorded' => [true], 'legacy merchant unknown' => [false]];
    }

    #[DataProvider('originalProviderBinding')]
    public function test_authorization_never_captures_and_signed_follow_up_requires_original_binding(bool $hasOriginalBinding): void
    {
        $order = $this->createOrderWithPaymobPayment('100.00');
        $currency = Currency::factory()->create(['code' => 'EGP']);
        $payment = Payment::where('order_id', $order->id)->sole();
        $gateway = PaymentGateway::where('tenant_id', $this->tenantId)->sole();
        $intent = PaymentIntent::create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'provider' => 'paymob',
            'amount' => '100.00',
            'currency_id' => $currency->id,
            'status' => PaymentIntentStatus::PENDING,
            'metadata' => $hasOriginalBinding ? ['provider_binding_fingerprint' => ProviderBinding::fingerprint($gateway)] : [],
        ]);
        $payment->update(['currency_id' => $currency->id, 'payment_intent_id' => $intent->id]);

        $payload = $this->validPaymobSuccessPayload();
        $payload['obj'] += ['is_auth' => true, 'is_capture' => false, 'amount_cents' => 10000, 'currency' => 'EGP'];
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        $authorization = PaymentEvent::where('event_type', 'payment.authorized')->sole();
        $case = PaymentReconciliationCase::where('payment_event_id', $authorization->id)->sole();
        $this->assertTrue((bool) $authorization->processed);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame('provider_authorization_only', $case->reason);
        $this->assertSame('needs_review', app(PaymentReconciliationCheck::class)->check($case, $authorization->id, null)->state);

        Queue::fake([ProcessPaymentWebhookJob::class]);
        $payload['obj']['is_capture'] = true;
        $this->assertTrue($this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET)));
        $capture = PaymentEvent::where('event_type', 'payment.succeeded')->sole();
        $capturePayload = $capture->payload;
        $originalAuthorization = $authorization->payload;
        $checker = app(PaymentReconciliationCheck::class);
        $legacyPayload = $capturePayload;
        $legacyPayload['_cartjoin_verified_observation']['proof'] = 'untrusted-legacy-field';
        $legacy = PaymentEvent::create([
            'tenant_id' => $this->tenantId, 'provider' => 'paymob', 'event_type' => 'payment.succeeded',
            'provider_event_id' => $capture->provider_event_id, 'payload' => $legacyPayload,
            'idempotency_key' => 'legacy-with-untrusted-metadata', 'processed' => true,
        ]);
        $this->assertSame('needs_review', $checker->check($case, $legacy->id, null)->state);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $result = $checker->check($case, $capture->id, null);
        if (! $hasOriginalBinding) {
            $this->assertSame('needs_review', $result->state);
            $this->assertSame('original_provider_binding_unavailable', $result->reason);
            $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
            $this->assertSame(0, DB::table('payment_reconciliation_case_events')->where('case_id', $case->id)
                ->where('type', ReconciliationEventType::EVIDENCE_APPLIED->value)->count());

            $this->paymentService->processWebhookEvent($capture->id, $payment->id, []);
            $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
            $this->assertTrue((bool) $capture->fresh()->processed);

            return;
        }

        $this->assertSame('resolved', $result->state);
        $this->assertSame('resolved', $checker->check($case, $capture->id, null)->state);
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame($originalAuthorization, $authorization->fresh()->payload);
        $this->assertSame($capturePayload, $capture->fresh()->payload);
        $this->assertFalse((bool) $capture->fresh()->processed);
        $this->assertSame(1, DB::table('payment_reconciliation_case_events')->where('case_id', $case->id)
            ->where('type', ReconciliationEventType::EVIDENCE_APPLIED->value)->count());
    }

    /**
     * The key is `{tenant}:{provider}:{provider_event_id}` — tenant-prefixed,
     * so two tenants replaying the same provider event id cannot collide —
     * and the provider event id is the transaction's own id off `obj`, not
     * the envelope's.
     */
    public function test_idempotency_key_is_tenant_provider_and_event_id(): void
    {
        $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();

        $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET));

        $event = PaymentEvent::first();
        $this->assertNotNull($event);
        $this->assertEquals($this->expectedIdempotencyKey(), $event->idempotency_key);
    }

    protected function expectedIdempotencyKey(): string
    {
        return $this->tenantId.':paymob:txn-123';
    }

    public function test_tenant_id_resolved_from_payment_not_payload(): void
    {
        $this->createOrderWithPaymobPayment('100.00');

        $payload = $this->validPaymobSuccessPayload();
        // A hostile payload claiming a different tenant must be ignored.
        $payload['tenant_id'] = 99999;

        $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET));

        $event = PaymentEvent::first();
        $this->assertNotNull($event);
        $this->assertEquals($this->tenantId, (int) $event->tenant_id);
    }

    public function test_unknown_provider_is_rejected(): void
    {
        $accepted = $this->paymentService->handleWebhook(
            'not-a-provider',
            $this->webhookRequest($this->validPaymobSuccessPayload(), self::HMAC_SECRET),
        );

        $this->assertFalse($accepted);
        $this->assertEquals(0, PaymentEvent::count());
    }

    /**
     * 079-multi-vendor-checkout: a succeeded webhook for an invoice-level
     * payment (order_id null) must mark the payment paid and mirror
     * `payment_status = paid` onto EVERY child order of the invoice, and
     * the after-commit listeners must move the invoice to paid.
     */
    public function test_succeeded_webhook_for_an_invoice_payment_marks_every_child_order_paid(): void
    {
        PaymentGateway::factory()->paymob(['hmac_secret' => self::HMAC_SECRET])->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $orderA = Order::factory()->create(['tenant_id' => $this->tenantId, 'grand_total' => '60.00']);
        $orderB = Order::factory()->create(['tenant_id' => $this->tenantId, 'user_id' => $orderA->user_id, 'grand_total' => '40.00']);

        $invoice = Invoice::create([
            'tenant_id' => $this->tenantId,
            'invoice_number' => 'INV-WH-'.uniqid(),
            'series' => 'standard',
            'user_id' => $orderA->user_id,
            'idempotency_key' => 'idem-wh-'.uniqid(),
            'currency_id' => 1,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => '100.00',
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED,
            'issued_at' => now(),
        ]);
        $orderA->forceFill(['invoice_id' => $invoice->id])->save();
        $orderB->forceFill(['invoice_id' => $invoice->id])->save();

        $payment = Payment::factory()->paymob()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'amount' => '100.00',
            'status' => PaymentStatus::PENDING,
            'provider_transaction_id' => 'txn-invoice-1',
        ]);

        $event = PaymentEvent::create([
            'tenant_id' => $this->tenantId,
            'provider' => 'paymob',
            'event_type' => 'payment.succeeded',
            'provider_event_id' => 'webhook-invoice-1',
            'payload' => [],
            'processed' => false,
            'idempotency_key' => $this->tenantId.':paymob:webhook-invoice-1',
        ]);

        $this->paymentService->processWebhookEvent((int) $event->id, (int) $payment->id, [
            'event_type' => 'payment.succeeded',
            'provider_event_id' => 'webhook-invoice-1',
            'provider_transaction_id' => 'txn-invoice-1',
            'status' => 'succeeded',
        ]);

        $this->assertEquals(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertTrue((bool) $event->fresh()->processed);
        $this->assertEquals(OrderPaymentStatus::PAID, $orderA->fresh()->payment_status);
        $this->assertEquals(OrderPaymentStatus::PAID, $orderB->fresh()->payment_status);
        $this->assertNotNull($orderA->fresh()->paid_at);
        $this->assertNotNull($orderB->fresh()->paid_at);
        $this->assertEquals(InvoiceStatus::PAID, $invoice->fresh()->status);
    }

    /**
     * Build a webhook Request whose body is signed with $secret, mirroring how
     * Paymob delivers the HMAC. Passing null omits the signature entirely.
     */
    protected function webhookRequest(array $payload, ?string $secret): Request
    {
        $rawBody = json_encode($payload);

        // Paymob does not sign the raw body: it signs the concatenation of a
        // fixed field list read off `obj`, in order, with no separator
        // (PaymobGateway::HMAC_FIELDS). Signing the body produced a value the
        // gateway could never match, so every "valid signature" case here was
        // silently exercising the rejection path.
        $query = $secret === null
            ? []
            : ['hmac' => hash_hmac('sha512', $this->paymobSignedPayload($payload['obj'] ?? []), $secret)];

        $request = Request::create(
            '/api/webhooks/payments/paymob?'.http_build_query($query),
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $rawBody,
        );

        return $request;
    }

    /**
     * Helper: create an order + pending Paymob payment for webhook tests.
     */
    protected function createOrderWithPaymobPayment(string $amount): Order
    {
        PaymentGateway::factory()->paymob(['hmac_secret' => self::HMAC_SECRET])->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => $amount,
        ]);

        Payment::factory()->paymob()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'amount' => $amount,
            'status' => PaymentStatus::PENDING,
            'provider_transaction_id' => 'txn-123',
        ]);

        return $order;
    }

    /**
     * The exact byte sequence Paymob signs, mirroring
     * PaymobGateway::concatenateHmacFields().
     *
     * @param  array<string, mixed>  $obj
     */
    protected function paymobSignedPayload(array $obj): string
    {
        $fields = [
            'amount_cents', 'created_at', 'currency', 'error_occured',
            'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure',
            'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan',
            'source_data.sub_type', 'source_data.type', 'success',
        ];

        $value = '';

        foreach ($fields as $field) {
            $raw = data_get($obj, $field);
            $value .= is_bool($raw) ? ($raw ? 'true' : 'false') : (string) ($raw ?? '');
        }

        return $value;
    }

    /**
     * Build a Paymob-shaped success payload referencing the order's payment.
     */
    protected function validPaymobSuccessPayload(): array
    {
        return [
            'id' => 'webhook-123',
            'type' => 'TRANSACTION.SUCCESS',
            'obj' => [
                'id' => 'txn-123',
                'success' => true,
                'pending' => false,
                'order' => [
                    'id' => 1,
                ],
            ],
        ];
    }
}
