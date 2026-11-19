<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\Product\App\Enums\ProductStatus;
use Tests\TestCase;

final class ReturnExchangeTest extends TestCase
{
    use BuildsReturnFixtures;
    use RefreshDatabase;

    public function test_like_for_like_exchange_places_one_zero_charge_replacement(): void
    {
        $this->setUpReturnFixtures();
        config(['orderreturn.exchanges_enabled' => true]);
        $returns = app(ReturnServiceInterface::class);
        $actor = $this->makeTenantAdmin();
        [$product, $variant] = $this->createProductWithVariant();
        $product->forceFill(['status' => ProductStatus::ACTIVE, 'published_at' => now()->subDay()])->saveQuietly();
        $variant->forceFill(['is_active' => 1, 'price' => '100.00'])->saveQuietly();
        $inventory = app(InventoryServiceInterface::class);
        $balance = $inventory->initBalance($variant);
        $balance->forceFill(['on_hand' => 2])->save();

        $order = $this->createDeliveredOrder();
        $order->addresses()->create(['tenant_id' => $this->tenantId, 'type' => 'shipping',
            'first_name' => 'Alex', 'last_name' => 'Buyer', 'phone' => '01000000001',
            'address_line_1' => 'Example street 10', 'city' => 'Cairo', 'country' => 'EG']);
        $lines = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ]);
        $return = $returns->create($order, $this->linePayload($lines), (int) $order->user_id, $this->tenantId);
        $returns->approve($return, $actor);
        $received = $returns->markReceived($return, [[
            'return_item_id' => (int) $return->items->sole()->id, 'quantity_received' => 1,
            'condition' => ReturnItemCondition::DAMAGED->value, 'restock' => false,
        ]], $actor);

        try {
            $returns->issueRefund($received, ReturnRefundMethod::EXCHANGE, $actor);
            self::fail('The refund action must reject exchange.');
        } catch (ReturnIneligibleException) {
            self::assertSame(ReturnStatus::RECEIVED, $received->refresh()->status);
        }

        $exchanged = $returns->exchange($received, $actor, 'Same variant replacement after inspection.');
        $replayed = $returns->exchange($received, $actor, 'Same variant replacement after inspection.');
        $replacement = $exchanged->retainedReplacement();
        self::assertSame(ReturnStatus::EXCHANGED, $exchanged->status);
        self::assertSame($exchanged->exchange_order_id, $replayed->exchange_order_id);
        self::assertNotNull($replacement);
        self::assertSame($variant->id, $replacement->items()->sole()->variant_id);
        self::assertSame('0.00', $replacement->grand_total);
        self::assertNull($replacement->invoice_id);
        self::assertSame(1, Order::where('replacement_for_return_id', $return->id)->count());
        self::assertSame(1, (int) $balance->refresh()->on_hand);
    }
}
