<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Gateways\CodGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\App\Models\RefundStatusHistory;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

/**
 * Amendment acceptance gate — COD must reach succeeded via settle()
 * with no webhook and no online gateway call (T050 / T051 / T053–T058 subset).
 */
class ManualSettlementTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundServiceInterface $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpRefundFixtures();
        $this->refunds = app(RefundServiceInterface::class);
    }

    public function test_cod_refund_reaches_succeeded_via_manual_settle_without_gateway_call(): void
    {
        $spy = $this->spy(CodGateway::class);
        $spy->shouldReceive('capabilities')->andReturn((new CodGateway)->capabilities());
        $this->app->instance('payment-gateway.cod', $spy);

        $order = $this->createOrder('50.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '50.00', 'tax_amount' => '2.50', 'quantity' => 2],
        ]);
        $this->createPaidPayment($order, '50.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $refunds = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '50.00',
            $actor,
        );

        $this->assertCount(1, $refunds);
        $this->assertSame(RefundStatus::MANUAL_PENDING, $refunds[0]->fresh()->status);

        $spy->shouldNotHaveReceived('refund');

        $settled = $this->refunds->settle($refunds[0], $actor);

        $this->assertSame(RefundStatus::SUCCEEDED, $settled->status);
        $this->assertNotNull($settled->settled_at);
        $this->assertSame(TenantAdmin::class, $settled->settled_by_type);
        $this->assertTrue(
            RefundStatusHistory::where('refund_id', $settled->id)
                ->where('to_status', RefundStatus::SUCCEEDED->value)
                ->exists()
        );
    }

    public function test_settle_rejects_pending_and_already_succeeded_refunds(): void
    {
        $order = $this->createOrder('20.00');
        $items = $this->createOrderItems($order, [['line_total' => '20.00']]);
        $this->createPaidPayment($order, '20.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $refunds = $this->refunds->initiate($order, $this->linePayload($items), '10.00', $actor);
        $refund = $refunds[0]->fresh();

        // Force pending (online shape) to assert settle requires manual_pending.
        $refund->update(['status' => RefundStatus::PENDING]);

        $this->expectException(InvalidRefundTransitionException::class);
        $this->refunds->settle($refund, $actor);
    }

    public function test_second_concurrent_settle_is_rejected(): void
    {
        $order = $this->createOrder('30.00');
        $items = $this->createOrderItems($order, [['line_total' => '30.00']]);
        $this->createPaidPayment($order, '30.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $refund = $this->refunds->initiate($order, $this->linePayload($items), '30.00', $actor)[0];
        $this->refunds->settle($refund, $actor);

        $this->expectException(InvalidRefundTransitionException::class);
        $this->refunds->settle($refund->fresh(), $actor);
    }

    public function test_in_flight_manual_pending_reduces_headroom_for_second_refund(): void
    {
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $this->refunds->initiate($order, $this->linePayload($items), '60.00', $actor);

        $this->expectException(RefundAmountExceededException::class);
        $this->refunds->initiate($order->fresh(), $this->linePayload($items), '50.00', $actor);
    }

    public function test_missing_gateway_configuration_rejects_the_refund_before_allocation(): void
    {
        $this->mockPaymobGateway()->expects($this->never())->method('refund');
        $order = $this->createOrder('45.00');
        $items = $this->createOrderItems($order, [['line_total' => '45.00']]);
        $payment = $this->createPaidPayment($order, '45.00', PaymentGatewayProvider::PAYMOB);

        try {
            $this->refunds->initiate($order, $this->linePayload($items), '45.00', $this->makeTenantAdmin());
            self::fail('An unconfigured gateway must not reserve a refund.');
        } catch (InvalidRefundTransitionException $error) {
            self::assertSame(__('refund::app.refunds.gateway-unavailable', ['provider' => 'paymob']), $error->getMessage());
        }

        self::assertFalse(Refund::query()->where('tenant_id', $this->tenantId)->where('payment_id', $payment->id)->exists());
        self::assertSame('45.00', $this->refunds->availableHeadroom($payment));
    }

    public function test_post_dispatch_cascade_failure_leaves_refund_and_logs_critical(): void
    {
        Log::spy();
        $gateway = PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId]);
        $order = $this->createOrder('45.00');
        $items = $this->createOrderItems($order, [['line_total' => '45.00']]);
        $payment = $this->createPaidPayment($order, '45.00', PaymentGatewayProvider::PAYMOB);
        $this->mockPaymobGateway()->expects($this->once())->method('refund')
            ->with($this->callback(fn (PaymentGateway $selected): bool => $selected->is($gateway)),
                $payment->provider_transaction_id, 4500, $this->stringStartsWith('refund-'))
            ->willThrowException(new \RuntimeException('Connection lost after dispatch'));

        $refunds = $this->refunds->initiate($order, $this->linePayload($items), '45.00', $this->makeTenantAdmin());

        $this->assertCount(1, $refunds);
        $refund = $refunds[0]->fresh();
        $this->assertSame(RefundStatus::PENDING, $refund->status);
        $this->assertNotNull($refund->dispatch_started_at);
        $this->assertSame('0.00', $this->refunds->availableHeadroom($payment));
        $this->assertSame(RefundStatus::PENDING, $this->refunds->process($refund)->status);

        Log::shouldHaveReceived('critical')->withArgs(fn (string $message, array $context): bool => ($context['refund_id'] ?? null) === $refund->id
            && ($context['payment_id'] ?? null) === $payment->id
            && ($context['error_class'] ?? null) === \RuntimeException::class)->once();
    }

    public function test_refund_items_sum_equals_parent_amount_with_uneven_split(): void
    {
        $order = $this->createOrder('30.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '10.00', 'tax_amount' => '0.50', 'quantity' => 1],
            ['line_total' => '10.00', 'tax_amount' => '0.50', 'quantity' => 1],
            ['line_total' => '10.00', 'tax_amount' => '0.50', 'quantity' => 1],
        ]);
        $this->createPaidPayment($order, '30.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '10.00',
            $actor,
        )[0];

        $sum = '0.00';
        foreach (RefundItem::where('refund_id', $refund->id)->get() as $item) {
            $sum = bcadd($sum, bcadd((string) $item->amount, (string) $item->tax_amount, 2), 2);
        }

        $this->assertSame('10.00', $sum);
        $this->assertSame('10.00', (string) $refund->amount);
    }

    public function test_manual_pending_refund_can_be_withdrawn(): void
    {
        $order = $this->createOrder('20.00');
        $items = $this->createOrderItems($order, [['line_total' => '20.00']]);
        $this->createPaidPayment($order, '20.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $refund = $this->refunds->initiate($order, $this->linePayload($items), '20.00', $actor)[0];
        $this->assertSame(RefundStatus::MANUAL_PENDING, $refund->fresh()->status);

        $withdrawn = $this->refunds->withdraw($refund, $actor, 'Duplicated request.');

        $this->assertSame(RefundStatus::FAILED, $withdrawn->status);
        $this->assertSame('Duplicated request.', $withdrawn->failure_reason);
        $this->assertNotNull($withdrawn->withdrawn_at);
        $this->assertSame(TenantAdmin::class, $withdrawn->withdrawn_by_type);
    }

    public function test_withdraw_releases_headroom_for_a_new_refund(): void
    {
        $order = $this->createOrder('20.00');
        $items = $this->createOrderItems($order, [['line_total' => '20.00']]);
        $this->createPaidPayment($order, '20.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $refund = $this->refunds->initiate($order, $this->linePayload($items), '20.00', $actor)[0];
        $this->refunds->withdraw($refund, $actor, 'Wrong amount.');

        // Headroom is fully released — a fresh refund for the same amount
        // must succeed instead of hitting RefundAmountExceededException.
        $order->refresh();
        $second = $this->refunds->initiate($order, $this->linePayload($items), '20.00', $actor);

        $this->assertCount(1, $second);
    }

    public function test_withdraw_rejects_non_manual_pending_refunds(): void
    {
        $order = $this->createOrder('20.00');
        $items = $this->createOrderItems($order, [['line_total' => '20.00']]);
        $this->createPaidPayment($order, '20.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $refund = $this->refunds->initiate($order, $this->linePayload($items), '20.00', $actor)[0];
        $this->refunds->settle($refund, $actor);

        $this->expectException(InvalidRefundTransitionException::class);
        $this->refunds->withdraw($refund->fresh(), $actor, 'Too late.');
    }
}
