<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Contracts\PaymentInitiatorInterface;
use Modules\Order\App\DTOs\PaymentInitiationResult;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Exceptions\CurrencyMismatchException;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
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

        $result = $this->paymentService->initiate($order);

        $this->assertInstanceOf(PaymentInitiationResult::class, $result);
        $this->assertNull($result->redirectUrl);

        $payment = Payment::where('order_id', $order->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals(PaymentStatus::AWAITING_CONFIRMATION, $payment->status);
        $this->assertEquals(PaymentGatewayProvider::COD, $payment->provider);
    }

    public function test_initiate_zero_total_settles_immediately(): void
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '0.00',
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ]);

        $result = $this->paymentService->initiate($order);

        $this->assertEquals('paid', $result->status);

        $payment = Payment::where('order_id', $order->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals(PaymentStatus::PAID, $payment->status);
        $this->assertEquals(PaymentGatewayProvider::SYSTEM_CREDIT, $payment->provider);
        $this->assertEquals('0.00', (string) $payment->amount);
    }

    public function test_zero_total_settlement_is_idempotent(): void
    {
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
        // Paymob only supports EGP; an order with a non-EGP currency should fail.
        PaymentGateway::factory()->paymob()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '100.00',
            'currency_id' => 999, // A currency that resolves to non-EGP code
        ]);

        $this->expectException(CurrencyMismatchException::class);
        $this->paymentService->initiate($order);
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

        // Should NOT throw — manual gateways accept any currency.
        $result = $this->paymentService->initiate($order);
        $this->assertInstanceOf(PaymentInitiationResult::class, $result);
    }
}
