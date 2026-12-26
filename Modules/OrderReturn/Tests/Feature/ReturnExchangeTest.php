<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RejectsModelWriteOnce;
use Tests\TestCase;

final class ReturnExchangeTest extends TestCase
{
    use BuildsReturnFixtures;
    use RefreshDatabase;
    use RejectsModelWriteOnce;

    private TenantAdmin $actor;

    private ReturnServiceInterface $returns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReturnFixtures();
        config(['orderreturn.exchanges_enabled' => true]);
        $this->returns = app(ReturnServiceInterface::class);
        $this->actor = $this->makeTenantAdmin();
    }

    /** @return array{ReturnRequest, ProductVariant} */
    private function inspectedReturn(?int $vendorId = null): array
    {
        [$product, $variant] = $this->createProductWithVariant($vendorId);
        $product->forceFill(['status' => ProductStatus::ACTIVE, 'published_at' => now()->subDay()])->saveQuietly();
        $variant->forceFill(['is_active' => 1, 'price' => '100.00'])->saveQuietly();

        $order = $this->createDeliveredOrder(vendorId: $vendorId);
        $order->addresses()->create(['tenant_id' => $this->tenantId, 'type' => 'shipping',
            'first_name' => 'Alex', 'last_name' => 'Buyer', 'phone' => '01000000001',
            'address_line_1' => 'Example street 10', 'city' => 'Cairo', 'country' => 'EG']);
        $lines = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ]);
        $return = $this->returns->create($order, $this->linePayload($lines), (int) $order->user_id, $this->tenantId);
        $this->returns->approve($return, $this->actor);
        $received = $this->returns->markReceived($return, [[
            'return_item_id' => (int) $return->items->sole()->id, 'quantity_received' => 1,
            'condition' => ReturnItemCondition::DAMAGED->value, 'restock' => false,
        ]], $this->actor);

        return [$received, $variant];
    }

    public function test_like_for_like_exchange_places_one_zero_charge_replacement(): void
    {
        [$received, $variant] = $this->inspectedReturn();
        $balance = app(InventoryServiceInterface::class)->initBalance($variant);
        $balance->forceFill(['on_hand' => 2])->save();

        try {
            $this->returns->issueRefund($received, ReturnRefundMethod::EXCHANGE, $this->actor);
            self::fail('The refund action must reject exchange.');
        } catch (ReturnIneligibleException) {
            self::assertSame(ReturnStatus::RECEIVED, $received->refresh()->status);
        }

        $exchanged = $this->returns->exchange($received, $this->actor, 'Same variant replacement after inspection.');
        $replayed = $this->returns->exchange($received, $this->actor, 'Same variant replacement after inspection.');
        $replacement = $exchanged->retainedReplacement();
        self::assertSame(ReturnStatus::EXCHANGED, $exchanged->status);
        self::assertSame($exchanged->exchange_order_id, $replayed->exchange_order_id);
        self::assertNotNull($replacement);
        self::assertSame($variant->id, $replacement->items()->sole()->variant_id);
        self::assertSame('0.00', $replacement->grand_total);
        self::assertNull($replacement->invoice_id);
        self::assertSame(1, Order::where('replacement_for_return_id', $received->id)->count());
        self::assertSame($balance->location_id, $replacement->fulfillment_location_id);
        self::assertSame(1, (int) $balance->refresh()->on_hand);
    }

    public static function replacementWrites(): array
    {
        return [
            'order' => [Order::class],
            'line' => [OrderItem::class],
            'address' => [OrderAddress::class],
            'transition history' => [OrderStatusHistory::class],
        ];
    }

    #[DataProvider('replacementWrites')]
    public function test_a_refused_replacement_write_cannot_consume_stock_or_complete_the_return(string $model): void
    {
        [$received, $variant] = $this->inspectedReturn();
        $balance = app(InventoryServiceInterface::class)->initBalance($variant);
        $balance->update(['on_hand' => 2]);
        $exchange = fn () => $this->returns->exchange($received, $this->actor, 'Replace the damaged item.');

        $this->rejectOnce($model, 'creating', $exchange);
        self::assertSame(ReturnStatus::RECEIVED, $received->refresh()->status);
        self::assertNull($received->exchange_order_id);
        self::assertSame(2, $balance->refresh()->on_hand);
        self::assertSame(0, $balance->reserved);
        $this->assertDatabaseMissing('orders', ['replacement_for_return_id' => $received->id]);
        $this->assertDatabaseMissing('inventory_reservations', ['variant_id' => $variant->id]);
        $this->assertDatabaseMissing('inventory_movements', ['variant_id' => $variant->id]);

        $replacement = $exchange()->retainedReplacement();
        self::assertNotNull($replacement);
        self::assertSame($variant->id, $replacement->items()->sole()->variant_id);
        self::assertSame('shipping', $replacement->addresses()->sole()->type);
        self::assertSame(1, $balance->refresh()->on_hand);
    }

    private function warehouse(bool $default = false): InventoryLocation
    {
        $branch = TenantBranch::forceCreate([
            'tenant_id' => $this->tenantId, 'status' => TenantBranchStatus::ACTIVE,
            'default_for_tenant_id' => $default ? $this->tenantId : null,
        ]);

        return InventoryLocation::create([
            'tenant_id' => $this->tenantId, 'tenant_branch_id' => $branch->id, 'code' => 'WH-'.$branch->id,
            'type' => InventoryLocationType::WAREHOUSE, 'is_active' => 1,
        ]);
    }

    public static function sellerCases(): array
    {
        return [
            'assigned fulfillment location' => [true, 2],
            'stock access only' => [false, 2],
            'assigned location out of stock' => [true, 0],
        ];
    }

    #[DataProvider('sellerCases')]
    public function test_vendor_replacement_never_uses_an_unassigned_default_branch(bool $canFulfill, int $stock): void
    {
        $vendor = $this->createVendor();
        TenantVendor::create([
            'tenant_id' => $this->tenantId, 'vendor_id' => $vendor->id, 'status' => TenantVendorStatus::APPROVED,
        ]);
        $default = $this->warehouse(default: true);
        $assigned = $this->warehouse();
        DB::table('branch_vendor_access')->insert([
            'tenant_id' => $this->tenantId, 'vendor_id' => $vendor->id, 'branch_id' => $assigned->tenant_branch_id,
            'can_stock' => (int) ! $canFulfill, 'can_fulfill' => (int) $canFulfill,
        ]);
        [$received, $variant] = $this->inspectedReturn($vendor->id);
        $inventory = app(InventoryServiceInterface::class);
        $elsewhere = $inventory->initBalance($variant, $default->id);
        $elsewhere->update(['on_hand' => 10]);
        $eligible = $inventory->initBalance($variant, $assigned->id);
        $eligible->update(['on_hand' => $stock]);

        $exchange = fn () => $this->returns->exchange($received, $this->actor, 'Replace the damaged item.');
        if ($canFulfill && $stock > 0) {
            $replacement = $exchange()->retainedReplacement();
            self::assertNotNull($replacement);
            self::assertSame($replacement->id, $exchange()->exchange_order_id);
            self::assertSame($vendor->id, $replacement->vendor_id);
            self::assertSame($assigned->tenant_branch_id, $replacement->tenant_branch_id);
            self::assertSame($assigned->id, $replacement->fulfillment_location_id);
            self::assertSame(1, $eligible->refresh()->on_hand);
            $this->assertDatabaseHas('inventory_reservations', [
                'tenant_id' => $this->tenantId, 'referenceable_id' => $replacement->id, 'location_id' => $assigned->id,
                'variant_id' => $variant->id, 'quantity' => 1, 'status' => InventoryReservationStatus::CONFIRMED->value,
            ]);
        } else {
            try {
                $exchange();
                self::fail('Stock outside the seller fulfillment scope cannot fund a replacement.');
            } catch (ReturnIneligibleException) {
                self::assertSame(ReturnStatus::RECEIVED, $received->refresh()->status);
                self::assertNull($received->exchange_order_id);
                $this->assertDatabaseMissing('orders', ['replacement_for_return_id' => $received->id]);
                $this->assertDatabaseMissing('inventory_reservations', ['variant_id' => $variant->id]);
                self::assertSame($stock, $eligible->refresh()->on_hand);
            }
        }
        self::assertSame(10, $elsewhere->refresh()->on_hand);
        self::assertSame(0, $elsewhere->reserved);
        self::assertSame(0, $eligible->reserved);
    }
}
