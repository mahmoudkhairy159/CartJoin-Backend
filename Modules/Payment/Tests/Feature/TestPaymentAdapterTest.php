<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Exceptions\InvoicePaymentUnavailable;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Gateways\TestPaymobGateway;
use Modules\Payment\App\Jobs\ReconcilePaymentWork;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

final class TestPaymentAdapterTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private PaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.test_adapter_enabled' => true]);
        Http::preventStrayRequests();
        Event::fake([PaymentSucceeded::class]);
        $this->tenant = $this->tenantInContext();
        // Signup origin deliberately differs from the current store.
        $this->buyer = User::factory()->create();
        $this->gateway = PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
    }

    private function initiate(): Payment
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id, 'grand_total' => '100.00']);
        $invoice = Invoice::create(['tenant_id' => $this->tenant->id, 'invoice_number' => 'INV-TEST-'.Str::uuid(),
            'series' => 'standard', 'user_id' => $this->buyer->id, 'idempotency_key' => (string) Str::uuid(),
            'currency_id' => $order->currency_id, 'subtotal' => '100.00', 'discount_total' => '0.00',
            'tax_total' => '0.00', 'shipping_total' => '0.00', 'grand_total' => '100.00', 'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED, 'issued_at' => now()]);
        $order->update(['invoice_id' => $invoice->id]);
        $result = app(PaymentServiceInterface::class)->initiate($invoice, 'paymob');
        self::assertTrue($result->isTest);
        self::assertNotNull($result->paymentId);
        self::assertNull($result->redirectUrl);

        return Payment::findOrFail($result->paymentId);
    }

    public function test_simulation_uses_persisted_money_and_existing_state_machine_without_network(): void
    {
        $payment = $this->initiate();
        $id = (string) Str::uuid();
        $simulator = app(TestPaymentServiceInterface::class);
        $paid = $simulator->simulate($payment->id, $this->buyer->id, $id, 'succeeded');
        self::assertSame('paid', $paid->status->value);
        self::assertSame('100.00', $paid->amount);
        self::assertSame('paid', $payment->invoice->orders->first()->fresh()->payment_status->value);
        self::assertSame('paid', $simulator->simulate($payment->id, $this->buyer->id, $id, 'succeeded')->status->value);
        self::assertSame(1, PaymentEvent::count());
        self::assertTrue((bool) PaymentEvent::first()->processed);
        Http::assertNothingSent();
    }

    public function test_decline_closes_the_invoice_and_releases_orders_instead_of_retrying_released_stock(): void
    {
        config(['payment.decline_retry_window_hours' => 24]);
        $payment = $this->initiate();
        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($this->tenant->id);
        $balance = InventoryBalance::create(['tenant_id' => $this->tenant->id, 'variant_id' => 1,
            'location_id' => $location->id, 'on_hand' => 10, 'reserved' => 0]);
        $hold = $inventory->reserve(1, 3, $payment->invoice->orders->sole(), $this->tenant->id);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'failed');
        $this->travel(23)->hours();
        app()->call([new ReconcilePaymentWork($this->tenant->id), 'handle']);
        self::assertSame(OrderStatus::PENDING, $payment->invoice->orders->first()->fresh()->status);
        self::assertSame(3, $balance->fresh()->reserved);
        $this->travel(1)->hour();
        app()->call([new ReconcilePaymentWork($this->tenant->id), 'handle']);
        app()->call([new ReconcilePaymentWork($this->tenant->id), 'handle']);
        self::assertSame(InvoiceStatus::CANCELLED, $payment->invoice->fresh()->status);
        self::assertSame(OrderStatus::CANCELLED, $payment->invoice->orders->first()->fresh()->status);
        self::assertSame('failed', $payment->fresh()->status->value);
        self::assertSame(InventoryReservationStatus::RELEASED, $hold->fresh()->status);
        self::assertSame(0, $balance->fresh()->reserved);
        self::assertSame(10, $balance->fresh()->on_hand);
        self::assertSame(1, $payment->invoice->orders->sole()->statusHistory()->count());
        $this->expectException(\InvalidArgumentException::class);
        app(PaymentServiceInterface::class)->initiateForCustomerOrder($payment->invoice->orders->first()->id, $this->tenant->id, $this->buyer->id, 'paymob');
    }

    public function test_released_stock_blocks_even_a_retry_within_the_decline_window(): void
    {
        $payment = $this->initiate();
        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($this->tenant->id);
        InventoryBalance::create(['tenant_id' => $this->tenant->id, 'variant_id' => 1,
            'location_id' => $location->id, 'on_hand' => 10, 'reserved' => 0]);
        $hold = $inventory->reserve(1, 3, $payment->invoice->orders->sole(), $this->tenant->id);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'failed');
        $inventory->releaseReservation($hold);
        $payments = app(PaymentServiceInterface::class);
        self::assertFalse($payments->invoicePaymentStatus($payment->invoice_id, $this->tenant->id, $this->buyer->id)['can_retry']);
        self::assertSame('closed', $payments->resumeCustomerInvoicePayment($payment->invoice_id, $this->tenant->id, $this->buyer->id)['state']);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_decline_blocks_a_new_attempt_before_the_order_listener_finishes(): void
    {
        config(['payment.decline_retry_window_hours' => 24]);
        Event::fake([PaymentFailed::class]);
        $payment = $this->initiate();
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'failed');
        $invoice = $payment->invoice->fresh();
        self::assertSame(InvoiceStatus::ISSUED, $invoice->status);

        $payments = app(PaymentServiceInterface::class);
        $this->travel(24)->hours();
        $action = $payments->customerInvoicePaymentAction($invoice->id, $this->tenant->id, $this->buyer->id);
        self::assertSame('closed', $action['state']);

        $this->expectException(InvoicePaymentUnavailable::class);
        $payments->initiate($invoice, 'paymob');
    }

    public function test_finished_attempt_does_not_accept_a_new_conflicting_event(): void
    {
        $payment = $this->initiate();
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'succeeded');
        $this->expectException(ValidationException::class);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'failed');
    }

    public function test_changed_outcome_for_the_same_event_conflicts(): void
    {
        $payment = $this->initiate();
        $id = (string) Str::uuid();
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, $id, 'succeeded');
        $this->expectException(HttpException::class);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, $id, 'failed');
    }

    public function test_other_store_cannot_read_or_simulate_the_global_buyers_own_payment(): void
    {
        $payment = $this->initiate();
        $this->actWithinTenant(Tenant::factory()->create());
        $this->expectException(ModelNotFoundException::class);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'succeeded');
    }

    public function test_another_buyer_cannot_simulate_a_payment(): void
    {
        $payment = $this->initiate();
        $this->expectException(ModelNotFoundException::class);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, User::factory()->create()->id, (string) Str::uuid(), 'succeeded');
    }

    public function test_real_payment_cannot_be_captured_by_simulator(): void
    {
        $payment = $this->initiate();
        $payment->update(['metadata' => null]);
        $this->expectException(HttpException::class);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'succeeded');
    }

    public function test_simulated_order_card_and_reference_inquiries_never_request_provider_evidence(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $driver = app('payment-gateway.paymob');
        self::assertInstanceOf(TestPaymobGateway::class, $driver);
        $this->gateway->config = ['api_key' => 'fixture'];

        self::assertNull($driver->savedCardToken($this->gateway, '1001'));
        self::assertNull($driver->lookupOrder($this->gateway, '1001'));
        self::assertNull($driver->lookupTransactionByReference($this->gateway, 'CJTEST-1001'));
        Http::assertNothingSent();
    }

    public function test_simulated_saved_card_charge_is_rejected_before_creating_a_provider_order(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $driver = app('payment-gateway.paymob');
        self::assertInstanceOf(TestPaymobGateway::class, $driver);
        $this->gateway->config = ['secret_key' => 'fixture', 'integration_id' => 1];

        try {
            $driver->chargeSavedCard($this->gateway, [
                'amount' => '10.00', 'currency' => 'EGP', 'order_reference' => 'CJTEST-1001',
                'billing_data' => [], 'notification_url' => 'https://merchant.example.test/confirmation',
            ], 'fixture-token', static fn () => self::fail('Unexpected provider order.'));
            self::fail('A simulator must reject recurring charges.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('payment', $error->errors());
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_simulation_is_inert_in_production_even_with_flag(): void
    {
        $payment = $this->initiate();
        $this->app->instance('env', 'production');
        self::assertInstanceOf(PaymobGateway::class, app('payment-gateway.paymob'));
        self::assertNotInstanceOf(TestPaymobGateway::class, app('payment-gateway.paymob'));
        $this->expectException(HttpException::class);
        app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->buyer->id, (string) Str::uuid(), 'succeeded');
    }

    public function test_simulation_endpoint_requires_login_and_valid_payload(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson('/api/user/v1/payments/1/simulate', [])->assertUnauthorized();
        $this->actingAs($this->buyer, 'user-api')->postJson('/api/user/v1/payments/1/simulate', [])->assertUnprocessable()->assertJsonPath('statusCode', 422);
    }

    public function test_authenticated_buyer_can_resume_and_simulate_only_in_the_payment_store(): void
    {
        $payment = $this->initiate();
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->actingAs($this->buyer, 'user-api');
        $this->getJson('/api/user/v1/payments/'.$payment->id)->assertOk()->assertJsonPath('data.test_actions_available', true)->assertJsonPath('data.retry_order_id', $payment->invoice->orders->first()->id);
        $this->getJson('/api/user/v1/invoices/'.$payment->invoice_id)->assertOk()->assertJsonPath('data.payment.id', $payment->id)->assertJsonPath('data.payment.test_actions_available', true);
        $this->getJson('/api/user/v1/payment/methods')->assertOk()->assertJsonPath('data.0.is_test_adapter', true);
        $this->postJson('/api/user/v1/payments/'.$payment->id.'/simulate', ['event_id' => (string) Str::uuid(), 'outcome' => 'failed'])->assertOk()->assertJsonPath('data.status', 'failed');
        $other = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $other->id);
        $this->getJson('/api/user/v1/payments/'.$payment->id)->assertNotFound();
        $this->postJson('/api/user/v1/payments/'.$payment->id.'/simulate', ['event_id' => (string) Str::uuid(), 'outcome' => 'succeeded'])->assertNotFound();
    }

    public function test_real_driver_never_sends_a_test_refund_to_paymob(): void
    {
        $this->expectException(ValidationException::class);
        try {
            (new PaymobGateway)->refund($this->gateway, 'CJTEST-TXN-1', 100, 'test-refund');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_test_refund_is_deterministic_and_rejects_real_references(): void
    {
        $driver = app(TestPaymobGateway::class);
        $a = $driver->refund($this->gateway, 'CJTEST-TXN-1', 100, 'same');
        self::assertTrue($a->successful);
        self::assertSame($a->providerRefundReference, $driver->refund($this->gateway, 'CJTEST-TXN-1', 100, 'same')->providerRefundReference);
        $this->expectException(ValidationException::class);
        $driver->refund($this->gateway, 'real-transaction', 100, 'same');
    }
}
