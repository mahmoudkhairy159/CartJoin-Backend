<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Events\OrderItemCommissionCreated;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Backs spec US4 — capture lifecycle: idempotency, snapshot immutability,
 * cross-tenant rejection, rollback safety.
 */
class CommissionCaptureTest extends TestCase
{
    use RefreshDatabase;

    private CreateOrderItemCommissionAction $action;

    private Tenant $tenant;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => 2,
            'commission_percentage' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->action = $this->app->make(CreateOrderItemCommissionAction::class);
    }

    private function makePaidOrderWithItem(string $lineTotal = '100.00', string $taxAmount = '0.00', int $quantity = 1): array
    {
        $productId = $this->createProductRow();
        $order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'currency_id' => 1,
            'grand_total' => $lineTotal,
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenant->id,
            'product_id' => $productId,
            'line_total' => $lineTotal,
            'tax_amount' => $taxAmount,
            'quantity' => $quantity,
        ]);

        return [$order, $item];
    }

    /**
     * Insert a product row directly to bypass the Product module's
     * translatable booting (which has an unrelated migration column issue
     * in the test env). Commission only needs products.vendor_id.
     */
    private function createProductRow(): int
    {
        return \DB::table('products')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'type' => 1,
            'status' => 1,
            'sku' => 'SKU-'.uniqid(),
            'slug' => 'p-'.uniqid(),
            'is_featured' => 0,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_capture_creates_one_commission_per_vendor_owned_item(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem('100.00', '0.00', 1);

        $commission = $this->action->execute($item);

        $this->assertNotNull($commission);
        $this->assertSame('10.00', (string) $commission->commission_amount); // 10% of 100
        $this->assertSame('100.00', (string) $commission->gross_amount);
        $this->assertSame('100.00', (string) $commission->commission_base_amount);
        $this->assertDatabaseCount('order_item_commissions', 1);
    }

    public function test_replayed_event_is_idempotent(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();

        $first = $this->action->execute($item);
        $second = $this->action->execute($item);

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('order_item_commissions', 1);
    }

    public function test_snapshot_remains_unchanged_after_rule_update(): void
    {
        // Capture with the 10% contract.
        [$order, $item] = $this->makePaidOrderWithItem('100.00');
        $commission = $this->action->execute($item);
        $originalAmount = $commission->commission_amount;
        $originalSource = $commission->resolution_source;

        // Now add a 25% rule at higher priority.
        CommissionRule::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'product_id' => null,
            'category_id' => null,
            'type' => 'percentage',
            'value' => '25.00',
            'priority' => 100,
            'status' => 'active',
        ]);

        // Re-capture — must return the existing snapshot, unchanged.
        $replay = $this->action->execute($item);

        $this->assertSame((string) $originalAmount, (string) $replay->commission_amount);
        $this->assertSame($originalSource, $replay->resolution_source);
    }

    public function test_item_with_deleted_product_is_skipped(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();
        // Detach the product so no vendor can be derived.
        $item->update(['product_id' => 999999]);

        $commission = $this->action->execute($item);

        $this->assertNull($commission);
        $this->assertDatabaseCount('order_item_commissions', 0);
    }

    public function test_cross_tenant_order_item_is_rejected(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();
        // Make the order's tenant disagree with the item's tenant.
        $order->update(['tenant_id' => 999999]);

        $commission = $this->action->execute($item);

        $this->assertNull($commission);
        $this->assertDatabaseCount('order_item_commissions', 0);
    }

    public function test_event_dispatched_after_capture(): void
    {
        Event::fake([OrderItemCommissionCreated::class]);

        [$order, $item] = $this->makePaidOrderWithItem();

        $this->action->execute($item);

        Event::assertDispatched(OrderItemCommissionCreated::class, function (OrderItemCommissionCreated $e) use ($item): bool {
            return $e->orderItemId === $item->id;
        });
    }
}
