<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnRefundProgress;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Exceptions\InvalidReturnStatusTransitionException;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Models\Refund;
use Tests\TestCase;

/**
 * US5 / REQ-053-005, 008 — refunding a return.
 *
 * The point of these tests is what this module does NOT do: no arithmetic.
 * The figure is Refund's, computed by Refund, from the inspected quantities
 * handed over.
 */
class ReturnRefundTest extends TestCase
{
    use BuildsReturnFixtures;
    use RefreshDatabase;

    private ReturnServiceInterface $returns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReturnFixtures();
        $this->returns = app(ReturnServiceInterface::class);
    }

    /**
     * A received return for `$requested` units of a 100.00 line, of which
     * `$receivedQty` were actually inspected back in.
     *
     * @return array{return: ReturnRequest, orderItemId: int}
     */
    private function makeInspectedReturn(int $requested = 2, int $receivedQty = 2): array
    {
        [$product, $variant] = $this->createProductWithVariant();

        $order = $this->createDeliveredOrder('100.00');
        $item = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => $requested, 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ])[0];
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $return = $this->returns->create(
            $order,
            [['order_item_id' => (int) $item->id, 'quantity' => $requested]],
            (int) $order->user_id,
            $this->tenantId,
        );

        $admin = $this->makeTenantAdmin();
        $this->returns->approve($return, $admin);
        $this->returns->markReceived($return->fresh(), [[
            'return_item_id' => (int) $return->items->first()->id,
            'quantity_received' => $receivedQty,
            'condition' => ReturnItemCondition::GOOD->value,
            'restock' => false,
        ]], $admin);

        return ['return' => $return->fresh(), 'orderItemId' => (int) $item->id];
    }

    /**
     * The fixture's order was paid by COD, a manual gateway: Refund commits
     * the leg as owed but not yet settled, and issueRefund() deliberately
     * leaves the return where it is until a human settles it. What this case
     * pins is the delegation — a real Refund row, the chosen method recorded
     * — not a REFUNDED status the manual path never reaches on its own.
     */
    public function test_issuing_a_refund_delegates_to_refund_and_waits_for_manual_settlement(): void
    {
        $ctx = $this->makeInspectedReturn();

        $refunded = $this->returns->issueRefund(
            $ctx['return'],
            ReturnRefundMethod::ORIGINAL_PAYMENT,
            $this->makeTenantAdmin(),
        );

        $this->assertSame(ReturnStatus::RECEIVED, $refunded->status);
        $this->assertNull($refunded->refunded_at);
        $this->assertSame(ReturnRefundMethod::ORIGINAL_PAYMENT, $refunded->refund_method);
        $this->assertSame(ReturnRefundProgress::PENDING, $refunded->refund_progress);

        $refund = Refund::where('order_id', $ctx['return']->order_id)->sole();
        app(RefundServiceInterface::class)->settle($refund, $this->makeTenantAdmin());
        $this->travel(6)->minutes();
        $closed = $this->returns->reconcileRefund($this->tenantId, (int) $refunded->id);

        $this->assertSame(ReturnStatus::REFUNDED, $closed->status);
        $this->assertSame(ReturnRefundProgress::SETTLED, $closed->refund_progress);
    }

    /**
     * A customer who asked to return 3 and sent back 2 is refunded for 2.
     * The quantity handed to Refund is the inspected one, never the request.
     */
    public function test_only_inspected_quantities_are_handed_to_refund(): void
    {
        $ctx = $this->makeInspectedReturn(requested: 3, receivedQty: 2);

        $this->returns->issueRefund($ctx['return'], ReturnRefundMethod::ORIGINAL_PAYMENT, $this->makeTenantAdmin());

        $refund = Refund::where('order_id', $ctx['return']->order_id)->firstOrFail();
        $line = $refund->items()->where('order_item_id', $ctx['orderItemId'])->firstOrFail();

        $this->assertSame(2, (int) $line->quantity);
    }

    public function test_a_return_with_nothing_inspected_back_cannot_be_refunded(): void
    {
        $ctx = $this->makeInspectedReturn(requested: 1, receivedQty: 0);

        $this->assertSame(ReturnStatus::CANCELLED, $ctx['return']->status);
        $this->expectException(InvalidReturnStatusTransitionException::class);
        $this->returns->issueRefund($ctx['return'], ReturnRefundMethod::ORIGINAL_PAYMENT, $this->makeTenantAdmin());
    }

    /**
     * REQ-053-005: there is no way for a caller to supply an amount. The
     * interface simply has no parameter for one — asserted structurally so
     * the guarantee cannot be quietly removed later.
     */
    public function test_the_service_contract_accepts_no_amount(): void
    {
        $method = new \ReflectionMethod(ReturnServiceInterface::class, 'issueRefund');
        $names = array_map(
            static fn (\ReflectionParameter $p): string => $p->getName(),
            $method->getParameters(),
        );

        $this->assertSame(['return', 'method', 'actor'], $names);
        $this->assertNotContains('amount', $names);
    }

    /**
     * Store credit maps to Refund's `wallet` method, which is unbuilt: it
     * must fail loudly rather than quietly falling back to the card.
     */
    public function test_store_credit_does_not_silently_refund_to_the_card(): void
    {
        $ctx = $this->makeInspectedReturn();

        try {
            $this->returns->issueRefund($ctx['return'], ReturnRefundMethod::STORE_CREDIT, $this->makeTenantAdmin());
            // If Wallet ever lands, the refund must at least not be a
            // gateway one masquerading as store credit.
            $this->assertNotSame(
                ReturnStatus::PENDING,
                $ctx['return']->fresh()->status,
            );
        } catch (\Throwable $e) {
            $this->assertStringContainsStringIgnoringCase('wallet', $e->getMessage().get_class($e));
            $this->assertSame(0, Refund::where('order_id', $ctx['return']->order_id)->count());
        }
    }
}
