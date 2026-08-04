<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

class RefundDispatchFailureTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    public function test_gateway_exception_after_commit_logs_critical_and_keeps_row(): void
    {
        Log::spy();

        $this->setUpRefundFixtures();
        $refunds = app(RefundServiceInterface::class);

        $this->app->bind('payment-gateway.paymob', fn () => new class
        {
            public function capabilities(): GatewayCapabilities
            {
                return new GatewayCapabilities(
                    kind: GatewayKind::ONLINE,
                    supportsWebhook: true,
                    supportsPartialRefund: true,
                    requiresProof: false,
                );
            }

            public function refund(...$args): never
            {
                throw new \RuntimeException('provider timeout');
            }
        });

        PaymentGateway::query()->create([
            'tenant_id' => $this->tenantId,
            'provider' => PaymentGatewayProvider::PAYMOB,
            'label' => 'Paymob',
            'is_active' => true,
            'config' => ['api_key' => 'x'],
            'sort_order' => 1,
        ]);

        $order = $this->createOrder('33.00');
        $items = $this->createOrderItems($order, [['line_total' => '33.00']]);
        $this->createPaidPayment($order, '33.00', PaymentGatewayProvider::PAYMOB);

        $created = $refunds->initiate(
            $order,
            $this->linePayload($items),
            '33.00',
            $this->makeTenantAdmin(),
        );

        $this->assertCount(1, $created);
        $this->assertTrue(Refund::where('id', $created[0]->id)->exists());
        $this->assertSame(RefundStatus::PENDING, $created[0]->fresh()->status);
        Log::shouldHaveReceived('critical')->atLeast()->once();
    }
}
