<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundProgress;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Tests\TestCase;

final class ReturnStandaloneRefundReconciliationTest extends TestCase
{
    use BuildsReturnFixtures;
    use RefreshDatabase;

    public function test_a_matching_settled_refund_can_be_linked_and_replayed_without_moving_funds(): void
    {
        $this->setUpReturnFixtures();
        $returns = app(ReturnServiceInterface::class);
        $refunds = app(RefundServiceInterface::class);
        $actor = $this->makeTenantAdmin();
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $item = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2, 'product_id' => $product->id, 'variant_id' => $variant->id],
        ])[0];
        $this->createPaidPayment($order, '100.00');
        $lines = [['order_item_id' => (int) $item->id, 'quantity' => 1]];

        [$refund] = $refunds->initiate($order, $lines, '50.00', $actor);
        $settled = $refunds->settle($refund, $actor);
        $return = $returns->create($order->fresh(), $lines, (int) $order->user_id, $this->tenantId);
        $return = $returns->approve($return, $actor);
        $received = $returns->markReceived($return, [[
            'return_item_id' => (int) $return->items()->sole()->id,
            'quantity_received' => 1,
            'condition' => ReturnItemCondition::GOOD->value,
        ]], $actor);

        $linked = $returns->reconcileStandaloneRefund($received, (int) $settled->id, $actor, 'Match the warehouse receipt.');
        $replayed = $returns->reconcileStandaloneRefund($received, (int) $settled->id, $actor, 'Match the warehouse receipt.');

        $this->assertSame(ReturnStatus::REFUNDED, $linked->status);
        $this->assertSame(ReturnRefundProgress::SETTLED, $linked->refund_progress);
        $this->assertSame((int) $settled->refund_command_id, (int) $linked->reconciled_refund_command_id);
        $this->assertSame($linked->id, $replayed->id);
        $this->assertSame('50.00', $refunds->settledTotalForOrder($order->fresh()));
        $this->assertDatabaseCount('refunds', 1);
        $this->assertSame(1, $linked->statusHistory()->where('to_status', ReturnStatus::REFUNDED->value)->count());
    }

    public function test_a_standalone_unit_refund_cannot_cross_an_open_return_claim_for_that_line(): void
    {
        $this->setUpReturnFixtures();
        $returns = app(ReturnServiceInterface::class);
        $refunds = app(RefundServiceInterface::class);
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $item = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'product_id' => $product->id, 'variant_id' => $variant->id],
        ])[0];
        $this->createPaidPayment($order, '100.00');
        $lines = [['order_item_id' => (int) $item->id, 'quantity' => 1]];
        $returns->create($order, $lines, (int) $order->user_id, $this->tenantId);

        try {
            $refunds->initiate($order, $lines, '100.00', $this->makeTenantAdmin());
            $this->fail('A separate refund cannot claim the same unit while a return is open.');
        } catch (InvalidRefundTransitionException) {
            $this->assertDatabaseCount('refund_commands', 0);
            $this->assertDatabaseCount('refunds', 0);
        }
    }
}
