<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class WebhookProcessingTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_invalid_signature_is_silently_dropped(): void
    {
        $order = $this->createOrderWithPaymobPayment('100.00');

        // A Paymob payload with no valid HMAC header — signature verification
        // fails and the service returns without writing any event row.
        $payload = $this->validPaymobSuccessPayload($order);

        $this->paymentService->handleWebhook('paymob', $payload, json_encode($payload));

        // No event recorded, no state change.
        $this->assertEquals(0, PaymentEvent::count());
        $payment = Payment::where('order_id', $order->id)->first();
        $this->assertEquals(PaymentStatus::PENDING, $payment->status);
    }

    public function test_orphan_webhook_event_is_quarantined_not_dropped(): void
    {
        // A valid-signature payload referencing a non-existent payment.
        // The event is recorded with processed=false and tenant_id=0.
        $payload = $this->validPaymobSuccessPayload(null);
        $payload['obj']['order']['id'] = '999999'; // Non-existent intent
        $payload['obj']['id'] = '999999'; // Non-existent transaction

        $this->paymentService->handleWebhook('paymob', $payload, json_encode($payload));

        $event = PaymentEvent::first();
        $this->assertNotNull($event);
        $this->assertFalse((bool) $event->processed);
        $this->assertEquals(0, (int) $event->tenant_id);
    }

    public function test_replayed_webhook_event_is_idempotent_noop(): void
    {
        $order = $this->createOrderWithPaymobPayment('100.00');

        $payload = $this->validPaymobSuccessPayload($order);
        $rawBody = json_encode($payload);

        // First ingestion.
        Event::fake();
        $this->paymentService->handleWebhook('paymob', $payload, $rawBody);

        // Process the dispatched job synchronously.
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--once' => true]);

        $firstPaymentSucceededCount = PaymentSucceeded::getListenersCount();

        // Replay the exact same event.
        $this->paymentService->handleWebhook('paymob', $payload, $rawBody);

        // Only one event row should exist — the replay was detected by
        // idempotency key and skipped.
        $this->assertEquals(1, PaymentEvent::where('idempotency_key', 'paymob:webhook-123')->count());
    }

    public function test_idempotency_key_is_provider_colon_event_id(): void
    {
        $order = $this->createOrderWithPaymobPayment('100.00');
        $payload = $this->validPaymobSuccessPayload($order);

        $this->paymentService->handleWebhook('paymob', $payload, json_encode($payload));

        $event = PaymentEvent::first();
        $this->assertNotNull($event);
        $this->assertEquals('paymob:webhook-123', $event->idempotency_key);
    }

    public function test_tenant_id_resolved_from_payment_not_payload(): void
    {
        $order = $this->createOrderWithPaymobPayment('100.00');

        $payload = $this->validPaymobSuccessPayload($order);

        $this->paymentService->handleWebhook('paymob', $payload, json_encode($payload));

        $event = PaymentEvent::first();
        $this->assertNotNull($event);
        // tenant_id comes from the matched Payment row, not the payload.
        $this->assertEquals($this->tenantId, (int) $event->tenant_id);
    }

    /**
     * Helper: create an order + pending Paymob payment for webhook tests.
     */
    protected function createOrderWithPaymobPayment(string $amount): Order
    {
        PaymentGateway::factory()->paymob()->create([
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
    protected function validPaymobSuccessPayload(?Order $order): array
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
