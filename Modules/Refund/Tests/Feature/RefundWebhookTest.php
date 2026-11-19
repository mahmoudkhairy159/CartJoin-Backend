<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Services\PaymentService;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\RefundStatusHistory;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

class RefundWebhookTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundServiceInterface $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
        $this->refunds = app(RefundServiceInterface::class);

        $driver = $this->createMock(PaymentGatewayInterface::class);
        $driver->method('capabilities')->willReturn(new GatewayCapabilities(
            kind: GatewayKind::ONLINE,
            supportsWebhook: true,
            supportsPartialRefund: true,
            requiresProof: false,
        ));
        $driver->method('refund')->willReturn(new RefundResult(
            successful: true,
            providerRefundReference: 'prov-ref-1',
            status: 'refunded',
        ));
        $this->app->instance('payment-gateway.paymob', $driver);
    }

    public function test_initiate_leaves_online_refund_pending_despite_sync_success(): void
    {
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $this->createPaidPayment($order, '80.00', PaymentGatewayProvider::PAYMOB);

        PaymentGateway::query()->create([
            'tenant_id' => $this->tenantId,
            'provider' => PaymentGatewayProvider::PAYMOB,
            'label' => 'Paymob',
            'is_active' => true,
            'config' => ['api_key' => 'test'],
            'sort_order' => 1,
        ]);

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '80.00',
            $this->makeTenantAdmin(),
        )[0]->fresh();

        $this->assertSame(RefundStatus::PENDING, $refund->status);
        $this->assertSame('prov-ref-1', $refund->provider_refund_id);
    }

    public function test_mark_succeeded_writes_history_and_transitions(): void
    {
        $order = $this->createOrder('15.00');
        $items = $this->createOrderItems($order, [['line_total' => '15.00']]);
        $this->createPaidPayment($order, '15.00', PaymentGatewayProvider::PAYMOB);

        PaymentGateway::query()->create([
            'tenant_id' => $this->tenantId,
            'provider' => PaymentGatewayProvider::PAYMOB,
            'label' => 'Paymob',
            'is_active' => true,
            'config' => ['api_key' => 'test'],
            'sort_order' => 1,
        ]);

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '15.00',
            $this->makeTenantAdmin(),
        )[0];

        $succeeded = $this->refunds->markSucceeded($refund, 'prov-ref-1');

        $this->assertSame(RefundStatus::SUCCEEDED, $succeeded->status);
        $this->assertTrue(
            RefundStatusHistory::where('refund_id', $succeeded->id)
                ->where('to_status', RefundStatus::SUCCEEDED->value)
                ->exists()
        );
    }

    public function test_payment_webhook_routes_refunded_status_to_mark_succeeded(): void
    {
        Currency::factory()->create(['id' => 1, 'code' => 'EGP']);
        $order = $this->createOrder('22.00');
        $items = $this->createOrderItems($order, [['line_total' => '22.00']]);
        $payment = $this->createPaidPayment($order, '22.00', PaymentGatewayProvider::PAYMOB);

        PaymentGateway::query()->create([
            'tenant_id' => $this->tenantId,
            'provider' => PaymentGatewayProvider::PAYMOB,
            'label' => 'Paymob',
            'is_active' => true,
            'config' => ['api_key' => 'test'],
            'sort_order' => 1,
        ]);

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '22.00',
            $this->makeTenantAdmin(),
        )[0]->fresh();

        $this->assertSame(RefundStatus::PENDING, $refund->status);

        /** @var PaymentService $paymentService */
        $paymentService = app(PaymentService::class);
        $method = new \ReflectionMethod($paymentService, 'processWebhookStatus');
        $method->setAccessible(true);
        $review = $method->invoke($paymentService, $payment->fresh(), 'refunded', [
            'event_type' => 'refund.succeeded',
            'provider_refund_id' => $refund->provider_refund_id,
            'amount' => '21.00',
            'currency' => $payment->currency->code,
            '_binding_fingerprint' => $refund->dispatch_binding_fingerprint,
        ]);
        $this->assertSame('refund_leg_unverified', $review);
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);

        $review = $method->invoke($paymentService, $payment->fresh(), 'refunded', [
            'event_type' => 'refund.succeeded',
            'amount' => '22.00',
            'currency' => $payment->currency->code,
            '_binding_fingerprint' => $refund->dispatch_binding_fingerprint,
        ]);
        $this->assertSame('refund_leg_unverified', $review);
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);

        $method->invoke($paymentService, $payment->fresh(), 'refunded', [
            'event_type' => 'refund.succeeded',
            'provider_refund_id' => $refund->provider_refund_id,
            'amount' => '22.00',
            'currency' => $payment->currency->code,
            '_binding_fingerprint' => $refund->dispatch_binding_fingerprint,
        ]);

        $this->assertSame(RefundStatus::SUCCEEDED, $refund->fresh()->status);
    }
}
