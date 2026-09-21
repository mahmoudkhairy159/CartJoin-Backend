<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * `GET /api/vendor/v1/orders?productId=<id>` — the Orders tab of the vendor
 * product detail page.
 *
 * `OrderFilter::productId()` already existed for the admin surface; these
 * cases pin that it is reachable through the vendor list AND that it can only
 * ever narrow, never widen, the vendor's own scope (which
 * `OrderService::listForVendor()` merges LAST).
 */
final class VendorOrderProductFilterTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendorA;

    private Vendor $vendorB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->vendorA = Vendor::factory()->create();
        $this->vendorB = Vendor::factory()->create();

        DB::table('tenant_vendors')->insert([
            ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendorA->id, 'status' => TenantVendorStatus::APPROVED->value, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendorB->id, 'status' => TenantVendorStatus::APPROVED->value, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // This suite drives the service directly, with no request to run
        // InitializeCurrentTenant. `CustomBaseRepository::getAll()` fails
        // CLOSED on a missing context, so without this every list would be
        // empty and the scoping assertions would pass vacuously.
        app(TenantContextInterface::class)->initialize(
            $this->tenant,
            Surface::VENDOR_ADMIN,
            Origin::UNIT_OF_WORK,
        );
    }

    public function test_product_id_narrows_the_vendor_order_list_to_that_product(): void
    {
        $target = $this->product($this->vendorA->id);
        $other = $this->product($this->vendorA->id);

        $matching = $this->order($this->vendorA->id, $target->id);
        $this->order($this->vendorA->id, $other->id);

        // Unfiltered first, so a vacuous empty list can never look like a pass.
        $this->assertCount(2, $this->list($this->vendorA->id, []));
        $this->assertSame([$matching->id], $this->list($this->vendorA->id, ['productId' => $target->id]));
    }

    /**
     * The query string must not be able to widen the vendor scope: asking for
     * another vendor's product returns nothing, not that vendor's order.
     */
    public function test_product_id_cannot_widen_the_scope_to_another_vendors_orders(): void
    {
        $productB = $this->product($this->vendorB->id);
        $orderB = $this->order($this->vendorB->id, $productB->id);

        // Vendor B genuinely sees it, so the empty result below is the scope
        // holding, not a broken fixture.
        $this->assertSame([$orderB->id], $this->list($this->vendorB->id, ['productId' => $productB->id]));
        $this->assertSame([], $this->list($this->vendorA->id, ['productId' => $productB->id]));
    }

    /** A forged `vendorId` in the query string is overridden by the merged-last scope. */
    public function test_a_forged_vendor_id_in_the_query_string_is_ignored(): void
    {
        $productB = $this->product($this->vendorB->id);
        $this->order($this->vendorB->id, $productB->id);

        $this->assertSame([], $this->list($this->vendorA->id, [
            'vendorId' => $this->vendorB->id,
            'productId' => $productB->id,
        ]));
    }

    /** @return array<int, int> */
    private function list(int $vendorId, array $filters): array
    {
        return app(OrderServiceInterface::class)
            ->listForVendor($this->tenant->id, $vendorId, $filters)
            ->pluck('id')->all();
    }

    private function product(int $vendorId): Product
    {
        return Product::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendorId,
            'status' => ProductStatus::ACTIVE,
        ]);
    }

    private function order(int $vendorId, int $productId): Order
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendorId,
            'currency_id' => 1,
            'status' => OrderStatus::PROCESSING,
            'payment_status' => PaymentStatus::PAID,
            'grand_total' => '10.00',
            'placed_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenant->id,
            // Frozen ownership snapshot (AUTH-001).
            'vendor_id' => $vendorId,
            'product_id' => $productId,
            'product_name' => 'Snapshot '.$productId,
            'quantity' => 1,
            'unit_price' => '10.00',
            'line_total' => '10.00',
        ]);

        return $order;
    }
}
