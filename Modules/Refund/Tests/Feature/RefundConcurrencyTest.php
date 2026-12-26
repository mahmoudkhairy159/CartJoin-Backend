<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Contracts\RefundFundingRepositoryInterface;
use Modules\Refund\App\Contracts\RefundRepositoryInterface;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Contracts\RefundSettlementRepositoryInterface;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\App\Services\RefundService;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

class RefundConcurrencyTest extends TestCase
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

    public function test_over_refund_is_rejected(): void
    {
        $order = $this->createOrder('25.00');
        $items = $this->createOrderItems($order, [['line_total' => '25.00']]);
        $this->createPaidPayment($order, '25.00');
        $actor = $this->makeTenantAdmin();

        $this->expectException(RefundAmountExceededException::class);
        $this->refunds->initiate($order, $this->linePayload($items), '30.00', $actor);
    }

    public function test_two_sequential_refunds_never_exceed_captured_amount(): void
    {
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '100.00');
        $actor = $this->makeTenantAdmin();

        $first = $this->refunds->initiate($order, $this->linePayload($items), '70.00', $actor);
        $this->assertCount(1, $first);

        try {
            $this->refunds->initiate($order->fresh(), $this->linePayload($items), '40.00', $actor);
            $this->fail('Expected RefundAmountExceededException');
        } catch (RefundAmountExceededException) {
            // expected — headroom reserved by first in-flight/succeeded legs
        }

        $reserved = Refund::where('order_id', $order->id)
            ->whereIn('status', RefundStatus::headroomReservingValues())
            ->get()
            ->reduce(fn (string $carry, Refund $r): string => bcadd($carry, (string) $r->amount, 2), '0.00');

        $this->assertTrue(bccomp($reserved, '100.00', 2) <= 0);
    }

    public function test_idempotency_replay_of_pending_legs_still_dispatches_gateway(): void
    {
        $probe = $this->bindPaymobProbe();

        $order = $this->createOrder('40.00');
        $items = $this->createOrderItems($order, [['line_total' => '40.00']]);
        $payment = $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::PAYMOB);
        $this->seedPendingCommand($order, $payment, $items, 'replay-key');

        $returned = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '40.00',
            $this->makeTenantAdmin(),
            'gateway',
            null,
            'replay-key',
        );

        $this->assertCount(1, $returned);
        $this->assertSame(1, Refund::count());
        $this->assertSame(1, $probe->refundCalls);
        $this->assertSame('prov-ref-race', $returned[0]->provider_refund_id);
        $this->assertSame(RefundStatus::PENDING, $returned[0]->status);

        $this->refunds->initiate(
            $order->fresh(),
            $this->linePayload($items),
            '40.00',
            $this->makeTenantAdmin(),
            'gateway',
            null,
            'replay-key',
        );

        $this->assertSame(1, $probe->refundCalls);
        $this->assertSame(1, Refund::count());
    }

    public function test_idempotency_key_race_still_dispatches_gateway_for_pending_legs(): void
    {
        $probe = $this->bindPaymobProbe();

        $order = $this->createOrder('40.00');
        $items = $this->createOrderItems($order, [['line_total' => '40.00']]);
        $payment = $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::PAYMOB);
        $seeded = $this->seedPendingCommand($order, $payment, $items, 'race-key');

        $service = new class(
            $this->app->make(RefundRepositoryInterface::class),
            $this->app,
            $this->app->make(RefundFundingRepositoryInterface::class),
            $this->app->make(RefundSettlementRepositoryInterface::class),
        ) extends RefundService
        {
            private int $lookups = 0;

            protected function findByIdempotencyKey(Order $order, string $idempotencyKey, ?string $sourceType, ?int $sourceId, ?string $fingerprint = null): array
            {
                $this->lookups++;

                if ($this->lookups === 1) {
                    return [];
                }

                return parent::findByIdempotencyKey($order, $idempotencyKey, $sourceType, $sourceId, $fingerprint);
            }

            public function validateAmount(Order $order, string $amount): void
            {
                // The winner already reserved headroom. A true concurrent
                // loser passed validateAmount before that write; this
                // isolates the unique-constraint catch path.
            }
        };

        $returned = $service->initiate(
            $order,
            $this->linePayload($items),
            '40.00',
            $this->makeTenantAdmin(),
            'gateway',
            null,
            'race-key',
        );

        $this->assertCount(1, $returned);
        $this->assertSame($seeded->id, $returned[0]->id);
        $this->assertSame(1, Refund::count());
        $this->assertSame(1, $probe->refundCalls);
        $this->assertSame('prov-ref-race', $returned[0]->provider_refund_id);
    }

    public function test_idempotency_replay_of_wallet_pending_legs_still_settles(): void
    {
        Event::fake([RefundSucceeded::class]);

        $order = $this->createOrder('25.00');
        $items = $this->createOrderItems($order, [['line_total' => '25.00']]);
        $payment = $this->createPaidPayment($order, '25.00');
        $this->seedPendingCommand(
            $order,
            $payment,
            $items,
            'wallet-replay-key',
            RefundStatus::MANUAL_PENDING,
            RefundDestination::WALLET,
        );

        $returned = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '25.00',
            $this->makeTenantAdmin(),
            'wallet',
            null,
            'wallet-replay-key',
        );

        $this->assertCount(1, $returned);
        $this->assertSame(RefundStatus::SUCCEEDED, $returned[0]->status);
        $this->assertSame(1, Refund::count());
        Event::assertDispatched(RefundSucceeded::class);
    }

    /**
     * @return object{refundCalls: int}
     */
    private function bindPaymobProbe(): object
    {
        $probe = new class
        {
            public int $refundCalls = 0;

            public function capabilities(): GatewayCapabilities
            {
                return new GatewayCapabilities(
                    kind: GatewayKind::ONLINE,
                    supportsWebhook: true,
                    supportsPartialRefund: true,
                    requiresProof: false,
                );
            }

            public function refund(...$args): RefundResult
            {
                $this->refundCalls++;

                return new RefundResult(
                    successful: true,
                    providerRefundReference: 'prov-ref-race',
                    status: 'refunded',
                );
            }
        };

        $this->app->instance('payment-gateway.paymob', $probe);

        PaymentGateway::query()->create([
            'tenant_id' => $this->tenantId,
            'provider' => PaymentGatewayProvider::PAYMOB,
            'label' => 'Paymob',
            'is_active' => true,
            'config' => ['api_key' => 'test'],
            'sort_order' => 1,
        ]);

        return $probe;
    }

    /**
     * @param  list<OrderItem>  $items
     */
    private function seedPendingCommand(
        Order $order,
        Payment $payment,
        array $items,
        string $idempotencyKey,
        RefundStatus $status = RefundStatus::PENDING,
        RefundDestination $destination = RefundDestination::ORIGINAL_PAYMENT,
    ): Refund {
        $command = RefundCommand::query()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'idempotency_key' => $idempotencyKey,
        ]);

        $refund = Refund::query()->create([
            'tenant_id' => $this->tenantId,
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'refund_command_id' => $command->id,
            'amount' => (string) $payment->amount,
            'currency_id' => $order->currency_id,
            'status' => $status,
            'destination' => $destination,
        ]);

        RefundItem::query()->create([
            'refund_id' => $refund->id,
            'order_item_id' => $items[0]->id,
            'quantity' => (int) $items[0]->quantity,
            'amount' => (string) $payment->amount,
            'tax_amount' => '0.00',
        ]);

        return $refund;
    }
}
