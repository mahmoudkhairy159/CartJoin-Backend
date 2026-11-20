<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnItem;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Tests\TestCase;

/**
 * US4 / REQ-053-004 — restocking qualifying lines through Inventory.
 *
 * Inventory owns the ledger; this module only records that a line has been
 * credited, which is what makes a repeat call a no-op.
 */
class ReturnRestockTest extends TestCase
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
     * A received return with two lines: one good, one damaged.
     *
     * @return array{return: ReturnRequest, good: int, damaged: int, variantId: int}
     */
    private function makeReceivedReturn(): array
    {
        [$product, $variant] = $this->createProductWithVariant();

        $order = $this->createDeliveredOrder();
        $items = $this->createOrderItems($order, [
            ['line_total' => '50.00', 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
            ['line_total' => '50.00', 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ]);
        $inventory = app(InventoryServiceInterface::class);
        $inventory->initBalance($variant)->update(['on_hand' => 2]);
        $inventory->confirmReservation($inventory->reserve((int) $variant->id, 2, $order, $this->tenantId));

        $return = $this->returns->create($order, $this->linePayload($items), (int) $order->user_id, $this->tenantId);
        $admin = $this->makeTenantAdmin();
        $this->returns->approve($return, $admin);

        $lines = $return->items->keyBy('order_item_id');
        $goodId = (int) $lines[$items[0]->id]->id;
        $damagedId = (int) $lines[$items[1]->id]->id;

        $this->returns->markReceived($return->fresh(), [
            ['return_item_id' => $goodId, 'quantity_received' => 1, 'condition' => ReturnItemCondition::GOOD->value, 'restock' => true],
            ['return_item_id' => $damagedId, 'quantity_received' => 1, 'condition' => ReturnItemCondition::DAMAGED->value, 'restock' => true],
        ], $admin);

        return [
            'return' => $return->fresh(),
            'good' => $goodId,
            'damaged' => $damagedId,
            'variantId' => (int) $variant->id,
        ];
    }

    public function test_only_qualifying_lines_are_restocked(): void
    {
        $ctx = $this->makeReceivedReturn();

        $this->returns->restock($ctx['return'], $this->makeTenantAdmin());

        // Good → credited. Damaged → never goes back on the shelf, whatever
        // the restock flag says; condition is an independent gate.
        $this->assertNotNull(ReturnItem::find($ctx['good'])->restocked_at);
        $this->assertNull(ReturnItem::find($ctx['damaged'])->restocked_at);
    }

    public function test_restocking_writes_one_positive_return_movement_per_qualifying_line(): void
    {
        $ctx = $this->makeReceivedReturn();

        $this->returns->restock($ctx['return'], $this->makeTenantAdmin());

        $movements = InventoryMovement::where('variant_id', $ctx['variantId'])
            ->where('type', InventoryMovementType::RETURN)
            ->get();

        $this->assertCount(1, $movements);
        $this->assertSame(1, (int) $movements->first()->quantity);
        $this->assertSame('return_restocked', $movements->first()->reason);
        $this->assertSame($ctx['return']->items->first()->getMorphClass(), $movements->first()->reference_type);
    }

    public function test_the_return_moves_to_restocked(): void
    {
        $ctx = $this->makeReceivedReturn();

        $restocked = $this->returns->restock($ctx['return'], $this->makeTenantAdmin());

        $this->assertSame(ReturnStatus::RESTOCKED, $restocked->status);
        $this->assertNotNull($restocked->restocked_at);
    }

    /**
     * A retry after a partial failure, or a double-click, must not credit
     * stock twice — and must not blow up on an invalid
     * restocked → restocked transition either.
     */
    public function test_restocking_twice_is_a_no_op(): void
    {
        $ctx = $this->makeReceivedReturn();
        $admin = $this->makeTenantAdmin();

        $this->returns->restock($ctx['return'], $admin);
        $again = $this->returns->restock($ctx['return']->fresh(), $admin);

        $this->assertSame(ReturnStatus::RESTOCKED, $again->status);
        $this->assertSame(
            1,
            InventoryMovement::where('variant_id', $ctx['variantId'])
                ->where('type', InventoryMovementType::RETURN)
                ->count(),
        );
    }

    public function test_restock_after_refund_preserves_the_financial_status_and_credits_stock_once(): void
    {
        $ctx = $this->makeReceivedReturn();
        $admin = $this->makeTenantAdmin();
        $refunded = $this->returns->transition($ctx['return'], ReturnStatus::REFUNDED, $admin);

        $result = $this->returns->restock($refunded, $admin);
        $this->returns->restock($refunded, $admin);

        $this->assertSame(ReturnStatus::REFUNDED, $result->status);
        $this->assertNotNull($result->restocked_at);
        $this->assertSame(1, InventoryMovement::where('variant_id', $ctx['variantId'])
            ->where('type', InventoryMovementType::RETURN)->count());
    }

    public function test_a_line_received_as_zero_is_not_restocked(): void
    {
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $items = $this->createOrderItems($order, [
            ['line_total' => '50.00', 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ]);

        $return = $this->returns->create($order, $this->linePayload($items), (int) $order->user_id, $this->tenantId);
        $admin = $this->makeTenantAdmin();
        $this->returns->approve($return, $admin);

        // Promised but never sent back.
        $closed = $this->returns->markReceived($return->fresh(), [[
            'return_item_id' => (int) $return->items->first()->id,
            'quantity_received' => 0,
            'condition' => ReturnItemCondition::GOOD->value,
            'restock' => true,
        ]], $admin);

        $this->returns->restock($return->fresh(), $admin);

        $this->assertSame(ReturnStatus::CANCELLED, $closed->status);
        $this->assertNull(ReturnItem::find((int) $return->items->first()->id)->restocked_at);
        $this->assertSame(0, InventoryMovement::where('variant_id', (int) $variant->id)->count());
    }
}
