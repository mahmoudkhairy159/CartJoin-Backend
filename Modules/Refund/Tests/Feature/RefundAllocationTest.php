<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\InvalidRefundLineException;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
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

    public function test_wallet_method_settles_via_internal_destination(): void
    {
        // The live service accepts Wallet as a destination and settles it
        // through the internal path (no external gateway) — the suite
        // previously asserted the removed feature-unavailable contract
        // (TEST-001).
        $order = $this->createOrder('10.00');
        $items = $this->createOrderItems($order, [['line_total' => '10.00']]);
        $this->createPaidPayment($order, '10.00');

        $refunds = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '10.00',
            $this->makeTenantAdmin(),
            'wallet',
        );

        $this->assertCount(1, $refunds);
        $this->assertSame(RefundDestination::WALLET, $refunds[0]->destination);
        $this->assertSame(RefundStatus::SUCCEEDED, $refunds[0]->fresh()->status);
    }

    public function test_cent_scale_rounding_never_exceeds_a_line_balance(): void
    {
        // BUG-008: three lines with 0.01 remaining each, refunding 0.02
        // total. Uncapped last-line absorption used to push the last line's
        // share to 0.02 — twice its own balance.
        $order = $this->createOrder('0.03');
        $items = $this->createOrderItems($order, [
            ['line_total' => '0.01'],
            ['line_total' => '0.01'],
            ['line_total' => '0.01'],
        ]);
        $this->createPaidPayment($order, '0.03', PaymentGatewayProvider::COD);

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '0.02',
            $this->makeTenantAdmin(),
        )[0];

        $sum = '0.00';
        foreach (RefundItem::where('refund_id', $refund->id)->get() as $item) {
            $gross = bcadd((string) $item->amount, (string) $item->tax_amount, 2);
            $this->assertLessThanOrEqual(0, bccomp($gross, '0.01', 2), "line {$item->order_item_id} gross {$gross} exceeds its 0.01 balance");
            $sum = bcadd($sum, $gross, 2);
        }

        $this->assertSame('0.02', $sum);
    }

    public function test_invalid_line_rejects_the_whole_command(): void
    {
        // BUG-005: a foreign/missing order_item_id used to be silently
        // dropped, redistributing its share onto the remaining valid lines.
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $lines = $this->linePayload($items);
        $lines[] = ['order_item_id' => 999999999, 'quantity' => 1];

        $before = Refund::count();

        $this->expectException(InvalidRefundLineException::class);

        try {
            $this->refunds->initiate($order, $lines, '100.00', $this->makeTenantAdmin());
        } finally {
            $this->assertSame($before, Refund::count());
        }
    }

    public function test_zero_amount_refund_is_rejected(): void
    {
        // API-001: a non-positive amount must never produce a "successful"
        // empty allocation.
        $order = $this->createOrder('50.00');
        $items = $this->createOrderItems($order, [['line_total' => '50.00']]);
        $this->createPaidPayment($order, '50.00', PaymentGatewayProvider::COD);

        $this->expectException(RefundAmountExceededException::class);
        $this->refunds->initiate($order, $this->linePayload($items), '0.00', $this->makeTenantAdmin());
    }

    public function test_idempotency_key_replay_returns_the_same_legs(): void
    {
        // BUG-004: retrying the same logical refund decision must not
        // allocate a second time or consume additional headroom.
        $order = $this->createOrder('40.00');
        $items = $this->createOrderItems($order, [['line_total' => '40.00']]);
        $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $first = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '20.00',
            $actor,
            'gateway',
            null,
            'test-key-1',
        );

        $second = $this->refunds->initiate(
            $order->fresh(),
            $this->linePayload($items),
            '20.00',
            $actor,
            'gateway',
            null,
            'test-key-1',
        );

        $this->assertSame(
            array_map(static fn (Refund $r): int => $r->id, $first),
            array_map(static fn (Refund $r): int => $r->id, $second),
        );
        $this->assertSame(1, Refund::count());
    }
}
