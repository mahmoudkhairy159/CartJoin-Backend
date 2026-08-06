<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

class RefundAllocationTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundServiceInterface $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
        $this->refunds = app(RefundServiceInterface::class);
    }

    public function test_two_payments_produce_two_refund_legs(): void
    {
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::COD);
        $this->createPaidPayment($order, '60.00', PaymentGatewayProvider::BANK_TRANSFER);

        $refunds = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '100.00',
            $this->makeTenantAdmin(),
        );

        $this->assertCount(2, $refunds);
        $total = array_reduce(
            $refunds,
            static fn (string $c, Refund $r): string => bcadd($c, (string) $r->amount, 2),
            '0.00',
        );
        $this->assertSame('100.00', $total);
    }

    public function test_preview_matches_initiate_and_writes_nothing(): void
    {
        $order = $this->createOrder('55.00');
        $items = $this->createOrderItems($order, [['line_total' => '55.00']]);
        $this->createPaidPayment($order, '55.00', PaymentGatewayProvider::COD);
        $lines = $this->linePayload($items);

        $before = Refund::count();
        $preview = $this->refunds->preview($order, $lines, '25.00');
        $this->assertSame($before, Refund::count());

        $refunds = $this->refunds->initiate($order, $lines, '25.00', $this->makeTenantAdmin());

        $this->assertSame($preview['requested_amount'], (string) $refunds[0]->amount);
        $this->assertSame($preview['legs'][0]['amount'], (string) $refunds[0]->amount);
        $this->assertSame('manual', $preview['legs'][0]['kind']);
    }

    public function test_system_credit_zero_headroom_is_rejected(): void
    {
        $order = $this->createOrder('0.00');
        $items = $this->createOrderItems($order, [['line_total' => '0.00']]);
        $this->createPaidPayment($order, '0.00', PaymentGatewayProvider::SYSTEM_CREDIT);

        $this->expectException(RefundAmountExceededException::class);
        $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '1.00',
            $this->makeTenantAdmin(),
        );
    }

    public function test_wallet_method_throws_feature_unavailable(): void
    {
        $order = $this->createOrder('10.00');
        $items = $this->createOrderItems($order, [['line_total' => '10.00']]);
        $this->createPaidPayment($order, '10.00');

        $this->expectException(FeatureUnavailableException::class);
        $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '10.00',
            $this->makeTenantAdmin(),
            'wallet',
        );
    }
}
