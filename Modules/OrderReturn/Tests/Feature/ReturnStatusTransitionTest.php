<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Exceptions\InvalidReturnStatusTransitionException;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnStatusHistory;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Tests\TestCase;

/**
 * US2 / REQ-053-002 — the state machine and its audit trail.
 */
class ReturnStatusTransitionTest extends TestCase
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

    private function makePendingReturn(int $quantity = 1): ReturnRequest
    {
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $item = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => $quantity, 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ])[0];

        return $this->returns->create(
            $order,
            [['order_item_id' => (int) $item->id, 'quantity' => $quantity]],
            (int) $order->user_id,
            $this->tenantId,
        );
    }

    public function test_create_opens_a_pending_return_with_a_number_items_and_a_history_row(): void
    {
        $return = $this->makePendingReturn(2);

        $this->assertSame(ReturnStatus::PENDING, $return->status);
        $this->assertMatchesRegularExpression('/-RTN-\d{6}-\d{4}$/', $return->return_number);
        $this->assertCount(1, $return->items);
        $this->assertSame(2, (int) $return->items->first()->quantity_requested);

        $this->assertDatabaseHas('return_status_history', [
            'return_request_id' => $return->id,
            'from_status' => null,
            'to_status' => ReturnStatus::PENDING->value,
        ]);
    }

    public function test_create_on_an_ineligible_order_throws_with_the_verdict_attached(): void
    {
        $order = $this->createUndeliveredOrder();
        $item = $this->createOrderItems($order, [['line_total' => '100.00']])[0];

        try {
            $this->returns->create(
                $order,
                [['order_item_id' => (int) $item->id, 'quantity' => 1]],
                (int) $order->user_id,
                $this->tenantId,
            );
            $this->fail('Expected ReturnIneligibleException.');
        } catch (ReturnIneligibleException $e) {
            $this->assertContains('order_not_delivered', $e->eligibility['reasons']);
        }

        $this->assertDatabaseCount('return_requests', 0);
    }

    public function test_approve_records_the_actor_the_timestamp_and_a_history_row(): void
    {
        $return = $this->makePendingReturn();
        $admin = $this->makeTenantAdmin();

        $approved = $this->returns->approve($return, $admin, 'Looks fine.');

        $this->assertSame(ReturnStatus::APPROVED, $approved->status);
        $this->assertNotNull($approved->approved_at);
        $this->assertSame((int) $admin->id, (int) $approved->approved_by_id);
        $this->assertSame($admin->getMorphClass(), $approved->approved_by_type);

        $this->assertDatabaseHas('return_status_history', [
            'return_request_id' => $return->id,
            'from_status' => ReturnStatus::PENDING->value,
            'to_status' => ReturnStatus::APPROVED->value,
            'comment' => 'Looks fine.',
        ]);
    }

    public function test_reject_stores_the_reason_separately_from_the_customer_reason(): void
    {
        $return = $this->makePendingReturn();

        $rejected = $this->returns->reject($return, $this->makeTenantAdmin(), 'Outside policy.');

        $this->assertSame(ReturnStatus::REJECTED, $rejected->status);
        $this->assertSame('Outside policy.', $rejected->rejection_reason);
        $this->assertNotNull($rejected->rejected_at);
    }

    public function test_a_transition_the_table_does_not_contain_is_refused(): void
    {
        $return = $this->makePendingReturn();

        // pending → restocked is not an edge: goods cannot be shelved before
        // anyone has approved or inspected them.
        $this->expectException(InvalidReturnStatusTransitionException::class);
        $this->returns->transition($return, ReturnStatus::RESTOCKED, $this->makeTenantAdmin());
    }

    public function test_a_terminal_status_cannot_move_again(): void
    {
        $return = $this->makePendingReturn();
        $rejected = $this->returns->reject($return, $this->makeTenantAdmin(), 'No.');

        $this->assertTrue($rejected->status->isTerminal());

        $this->expectException(InvalidReturnStatusTransitionException::class);
        $this->returns->transition($rejected, ReturnStatus::APPROVED, $this->makeTenantAdmin());
    }

    public function test_mark_received_records_inspection_and_caps_received_at_requested(): void
    {
        $return = $this->makePendingReturn(2);
        $admin = $this->makeTenantAdmin();
        $this->returns->approve($return, $admin);

        $itemId = (int) $return->items->first()->id;

        $received = $this->returns->markReceived($return->fresh(), [[
            'return_item_id' => $itemId,
            // An inspector typo: more sent back than was ever requested.
            'quantity_received' => 5,
            'condition' => ReturnItemCondition::GOOD->value,
            'restock' => true,
        ]], $admin);

        $this->assertSame(ReturnStatus::RECEIVED, $received->status);

        $line = $received->items->firstWhere('id', $itemId);
        // Capped at quantity_requested — an inspection must not conjure
        // refundable units out of nothing.
        $this->assertSame(2, (int) $line->quantity_received);
        $this->assertSame(ReturnItemCondition::GOOD, $line->condition);
        $this->assertNotNull($line->inspected_at);
    }

    /**
     * The write-off shortcut: a received return where nothing qualifies for
     * restocking must still be refundable, so received → refunded is a real
     * edge rather than a hole in the machine.
     */
    public function test_received_can_go_straight_to_refunded_without_restocking(): void
    {
        $this->assertTrue(ReturnStatus::RECEIVED->canTransitionTo(ReturnStatus::REFUNDED));
        $this->assertTrue(ReturnStatus::RECEIVED->canTransitionTo(ReturnStatus::RESTOCKED));
        $this->assertTrue(ReturnStatus::RESTOCKED->canTransitionTo(ReturnStatus::REFUNDED));
    }

    public function test_every_transition_appends_exactly_one_history_row(): void
    {
        $return = $this->makePendingReturn();
        $admin = $this->makeTenantAdmin();

        $this->returns->approve($return, $admin);
        $this->returns->markReceived($return->fresh(), [[
            'return_item_id' => (int) $return->items->first()->id,
            'quantity_received' => 1,
            'condition' => ReturnItemCondition::GOOD->value,
        ]], $admin);

        // create (→pending), approve (→approved), markReceived (→received)
        $this->assertSame(3, ReturnStatusHistory::where('return_request_id', $return->id)->count());
    }
}
