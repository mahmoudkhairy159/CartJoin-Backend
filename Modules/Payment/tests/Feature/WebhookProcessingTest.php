<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class WebhookProcessingTest extends TestCase
{
    use RefreshDatabase;

    protected const HMAC_SECRET = 'test-hmac-secret';

    protected PaymentServiceInterface $paymentService;

    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentService = app(PaymentServiceInterface::class);
        $this->tenant = Tenant::factory()->create();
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
    }

    public function test_replayed_webhook_event_is_idempotent_noop(): void
    {
        $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();

        $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET));
        $accepted = $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET));

        // A replay is a successful no-op, not a rejection.
        $this->assertTrue($accepted);
        $this->assertEquals(1, PaymentEvent::where('idempotency_key', 'paymob:webhook-123')->count());
    }

    public function test_idempotency_key_is_provider_colon_event_id(): void
    {
        $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload();

        $this->paymentService->handleWebhook('paymob', $this->webhookRequest($payload, self::HMAC_SECRET));

        $event = PaymentEvent::first();
        $this->assertNotNull($event);
        $this->assertEquals('paymob:webhook-123', $event->idempotency_key);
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
     * Build a webhook Request whose body is signed with $secret, mirroring how
     * Paymob delivers the HMAC. Passing null omits the signature entirely.
     */
    protected function webhookRequest(array $payload, ?string $secret): Request
    {
        $rawBody = json_encode($payload);

        $query = $secret === null
            ? []
            : ['hmac' => hash_hmac('sha512', $rawBody, $secret)];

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
     * Build a Paymob-shaped success payload referencing the order's payment.
     */
    protected function validPaymobSuccessPayload(): array
    {
        return [
            'id' => 'webhook-123',
            'type' => 'TRANSACTION.SUCCESS',
            'obj' => [
                'id' => 'txn-123',
                'order' => [
                    'id' => 1,
                ],
            ],
        ];
    }
}
