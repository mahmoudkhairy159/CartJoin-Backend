<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Http\Requests\Tenant\Refund\PreviewRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\StoreRefundRequest;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

/**
 * Regression cover for duplicate order_item_id entries in a refund payload.
 *
 * Every line's balance is computed against the same unmodified
 * order_items.refunded_amount, so naming a line twice used to contribute its
 * balance to total_refundable twice. That inflated the ceiling validateAmount()
 * trusts — letting a request release more than the line actually owed — and,
 * when both entries landed in the same payment leg, collided on
 * UNIQUE(refund_id, order_item_id) with an unhandled QueryException.
 */
class RefundDuplicateLineTest extends TestCase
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

    public function test_duplicate_line_does_not_double_count_refundable_balance(): void
    {
        // One line worth 100.00 — repeated twice in the payload.
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2],
        ]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $preview = $this->refunds->preview(
            $order,
            [
                ['order_item_id' => (int) $items[0]->id],
                ['order_item_id' => (int) $items[0]->id],
            ],
            '100.00',
        );

        // 100.00, not 200.00 — and the line appears once.
        $this->assertSame('100.00', $preview['total_refundable']);
        $this->assertCount(1, $preview['lines']);
    }

    public function test_duplicate_line_cannot_over_refund_beyond_line_balance(): void
    {
        // The payment has 200.00 of headroom, so only the (previously
        // double-counted) line balance stands between this request and an
        // over-refund of the line itself.
        $order = $this->createOrder('200.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2],
        ]);
        $this->createPaidPayment($order, '200.00', PaymentGatewayProvider::COD);

        $this->expectException(RefundAmountExceededException::class);

        $this->refunds->initiate(
            $order,
            [
                ['order_item_id' => (int) $items[0]->id],
                ['order_item_id' => (int) $items[0]->id],
            ],
            '150.00',
            $this->makeTenantAdmin(),
        );
    }

    public function test_duplicate_line_writes_one_refund_item_not_a_unique_violation(): void
    {
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2],
        ]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $refunds = $this->refunds->initiate(
            $order,
            [
                ['order_item_id' => (int) $items[0]->id],
                ['order_item_id' => (int) $items[0]->id],
            ],
            '100.00',
            $this->makeTenantAdmin(),
        );

        $refundIds = array_map(static fn (Refund $r): int => (int) $r->id, $refunds);

        $this->assertSame(1, RefundItem::whereIn('refund_id', $refundIds)->count());
        $this->assertSame(2, (int) RefundItem::whereIn('refund_id', $refundIds)->sum('quantity'));
    }

    public function test_duplicate_line_takes_the_widest_requested_quantity(): void
    {
        // 4 units × 25.00. Asking for 1 and then 3 of the same line must
        // resolve to 3 units (75.00), not 1 and not 4.
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 4],
        ]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $preview = $this->refunds->preview(
            $order,
            [
                ['order_item_id' => (int) $items[0]->id, 'quantity' => 1],
                ['order_item_id' => (int) $items[0]->id, 'quantity' => 3],
            ],
            '75.00',
        );

        $this->assertSame('75.00', $preview['total_refundable']);
        $this->assertSame(3, $preview['lines'][0]['refundable_quantity']);
    }

    public function test_omitted_quantity_wins_over_an_explicit_one(): void
    {
        // A line with no quantity means "all remaining units" and must not be
        // narrowed by a sibling entry that named a smaller quantity.
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 4],
        ]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $preview = $this->refunds->preview(
            $order,
            [
                ['order_item_id' => (int) $items[0]->id, 'quantity' => 1],
                ['order_item_id' => (int) $items[0]->id],
            ],
            '100.00',
        );

        $this->assertSame('100.00', $preview['total_refundable']);
        $this->assertSame(4, $preview['lines'][0]['refundable_quantity']);
    }

    public function test_distinct_lines_are_still_summed_independently(): void
    {
        // Guard against the dedupe over-collapsing genuinely different lines.
        $order = $this->createOrder('150.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2],
            ['line_total' => '50.00', 'quantity' => 1],
        ]);
        $this->createPaidPayment($order, '150.00', PaymentGatewayProvider::COD);

        $preview = $this->refunds->preview($order, $this->linePayload($items), '150.00');

        $this->assertSame('150.00', $preview['total_refundable']);
        $this->assertCount(2, $preview['lines']);
    }

    /**
     * Defense in depth: the service dedupes, but the request layer rejects the
     * payload outright so a duplicate never reaches allocation at all.
     */
    public function test_duplicate_line_fails_store_request_validation(): void
    {
        $payload = [
            'lines' => [
                ['order_item_id' => 1],
                ['order_item_id' => 1],
            ],
            'amount' => '100.00',
        ];

        $validator = Validator::make($payload, (new StoreRefundRequest)->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('lines.1.order_item_id', $validator->errors()->toArray());
    }

    public function test_duplicate_line_fails_preview_request_validation(): void
    {
        $payload = [
            'lines' => [
                ['order_item_id' => 7],
                ['order_item_id' => 7],
            ],
            'amount' => '10.00',
        ];

        $validator = Validator::make($payload, (new PreviewRefundRequest)->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('lines.1.order_item_id', $validator->errors()->toArray());
    }

    public function test_distinct_lines_pass_store_request_validation(): void
    {
        $payload = [
            'lines' => [
                ['order_item_id' => 1],
                ['order_item_id' => 2],
            ],
            'amount' => '100.00',
            // BE-1: the key is required on the standalone create endpoint.
            'idempotency_key' => 'distinct-lines-test',
        ];

        $validator = Validator::make($payload, (new StoreRefundRequest)->rules());

        $this->assertFalse($validator->fails());
    }
}
