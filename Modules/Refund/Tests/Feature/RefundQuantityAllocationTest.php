<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

/**
 * Regression cover for the requested-quantity contract.
 *
 * Before these, `quantity` on a refund line was decorative: it never capped
 * the money released, and every payment leg of a split-tender order wrote the
 * full requested quantity, inflating order_items.refunded_qty by the number
 * of legs.
 */
class RefundQuantityAllocationTest extends TestCase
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

    public function test_requested_quantity_caps_the_refundable_balance(): void
    {
        // 5 units × 20.00 = 100.00 on one line.
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 5],
        ]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        // Asking for 2 of 5 units must expose 40.00, not the whole line.
        $balances = $this->refunds->preview(
            $order,
            [['order_item_id' => (int) $items[0]->id, 'quantity' => 2]],
            '40.00',
        );

        $this->assertSame('40.00', $balances['total_refundable']);
        $this->assertSame(2, $balances['lines'][0]['refundable_quantity']);
    }

    public function test_refund_exceeding_requested_quantity_value_is_rejected(): void
    {
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 5],
        ]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        // 2 units are worth 40.00 — 60.00 must not be allocatable.
        $this->expectException(RefundAmountExceededException::class);

        $this->refunds->initiate(
            $order,
            [['order_item_id' => (int) $items[0]->id, 'quantity' => 2]],
            '60.00',
            $this->makeTenantAdmin(),
        );
    }

    public function test_split_tender_does_not_double_count_refunded_quantity(): void
    {
        // One line of 2 units × 50.00, paid by two manual payments.
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2],
        ]);
        $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::COD);
        $this->createPaidPayment($order, '60.00', PaymentGatewayProvider::BANK_TRANSFER);

        $refunds = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '100.00',
            $this->makeTenantAdmin(),
        );

        $this->assertCount(2, $refunds);

        // Two legs, but the line only ever had 2 units to give back.
        $totalQty = RefundItem::whereIn('refund_id', array_map(
            static fn (Refund $r): int => (int) $r->id,
            $refunds,
        ))->sum('quantity');

        $this->assertSame(2, (int) $totalQty);
    }

    public function test_refunded_qty_cache_never_exceeds_line_quantity(): void
    {
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2],
        ]);
        $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::COD);
        $this->createPaidPayment($order, '60.00', PaymentGatewayProvider::BANK_TRANSFER);

        $refunds = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '100.00',
            $this->makeTenantAdmin(),
        );

        $admin = $this->makeTenantAdmin();

        foreach ($refunds as $refund) {
            $this->refunds->settle($refund, $admin);
        }

        $line = OrderItem::find($items[0]->id);

        $this->assertSame(2, (int) $line->refunded_qty);
        $this->assertSame(0, bccomp('100.00', (string) $line->refunded_amount, 2));
    }

    public function test_fully_refunded_line_is_dropped_from_further_requests(): void
    {
        $order = $this->createOrder('50.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '50.00', 'quantity' => 1, 'refunded_amount' => '50.00'],
        ]);
        $this->createPaidPayment($order, '50.00', PaymentGatewayProvider::COD);

        $this->expectException(RefundAmountExceededException::class);

        $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '10.00',
            $this->makeTenantAdmin(),
        );
    }
}
