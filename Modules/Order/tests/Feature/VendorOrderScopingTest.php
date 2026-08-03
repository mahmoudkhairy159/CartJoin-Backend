<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Http\Controllers\Vendor\OrderController;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderResource;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Services\OrderService;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

class VendorOrderScopingTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected Vendor $vendorA;
    protected Vendor $vendorB;
    protected VendorAdmin $vendorAdminA;
    protected VendorAdmin $vendorAdminB;
    protected Order $multiVendorOrder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();

        $this->vendorA = Vendor::factory()->create();
        $this->vendorB = Vendor::factory()->create();

        // Create approved tenant-vendor links
        DB::table('tenant_vendors')->insert([
            ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendorA->id, 'status' => TenantVendorStatus::APPROVED->value, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendorB->id, 'status' => TenantVendorStatus::APPROVED->value, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->vendorAdminA = VendorAdmin::factory()->create(['vendor_id' => $this->vendorA->id]);
        $this->vendorAdminB = VendorAdmin::factory()->create(['vendor_id' => $this->vendorB->id]);

        // Create products for each vendor
        $productA = Product::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendorA->id,
            'status' => ProductStatus::ACTIVE,
        ]);
        $variantA = ProductVariant::factory()->create([
            'product_id' => $productA->id,
            'tenant_id' => $this->tenant->id,
            'is_active' => true,
        ]);

        $productB = Product::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendorB->id,
            'status' => ProductStatus::ACTIVE,
        ]);
        $variantB = ProductVariant::factory()->create([
            'product_id' => $productB->id,
            'tenant_id' => $this->tenant->id,
            'is_active' => true,
        ]);

        // Create a multi-vendor order
        $user = \Modules\User\App\Models\User::factory()->create();

        $this->multiVendorOrder = Order::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'order_number' => '001-202601-00010',
            'status' => OrderStatus::PROCESSING,
            'currency_id' => 1,
            'subtotal' => '200.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '20.00',
            'shipping_total' => '10.00',
            'grand_total' => '230.00',
            'payment_status' => \Modules\Order\App\Enums\PaymentStatus::PAID,
            'shipping_status' => \Modules\Order\App\Enums\ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);

        // Add items from both vendors
        OrderItem::create([
            'order_id' => $this->multiVendorOrder->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variantA->id,
            'product_id' => $productA->id,
            'product_name' => $productA->name,
            'variant_name' => $variantA->name,
            'sku' => $variantA->sku,
            'unit_price' => '100.00',
            'unit_discount' => '0.00',
            'tax_amount' => '10.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        OrderItem::create([
            'order_id' => $this->multiVendorOrder->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variantB->id,
            'product_id' => $productB->id,
            'product_name' => $productB->name,
            'variant_name' => $variantB->name,
            'sku' => $variantB->sku,
            'unit_price' => '100.00',
            'unit_discount' => '0.00',
            'tax_amount' => '10.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        // Add shipping address
        OrderAddress::create([
            'order_id' => $this->multiVendorOrder->id,
            'tenant_id' => $this->tenant->id,
            'type' => 'shipping',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'phone' => '+1234567890',
            'address_line_1' => '123 Main St',
            'city' => 'Cairo',
            'state' => 'Cairo',
            'country' => 'EG',
            'postal_code' => '12345',
        ]);
    }

    // -----------------------------------------------------------------
    // T019: Cross-vendor access returns 404
    // -----------------------------------------------------------------

    public function test_cross_vendor_access_returns_404(): void
    {
        // Vendor B should not see Vendor A's items
        $this->expectException(ModelNotFoundException::class);

        $controller = $this->app->make(Vendor\OrderController::class);

        // Use reflection to call the protected method
        $reflection = new \ReflectionMethod($controller, 'ensureVendorOwnsOrderItems');
        $reflection->setAccessible(true);

        // Vendor B trying to access this order — Vendor B owns item 2,
        // but we'll create an order that ONLY has Vendor A's items
        $orderOnlyA = Order::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => \Modules\User\App\Models\User::factory()->create()->id,
            'order_number' => '001-202601-00020',
            'status' => OrderStatus::PROCESSING,
            'currency_id' => 1,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '10.00',
            'shipping_total' => '5.00',
            'grand_total' => '115.00',
            'payment_status' => \Modules\Order\App\Enums\PaymentStatus::PAID,
            'shipping_status' => \Modules\Order\App\Enums\ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);

        // Only Vendor A's product
        $productA = Product::where('vendor_id', $this->vendorA->id)->first();
        $variantA = ProductVariant::where('product_id', $productA->id)->first();

        OrderItem::create([
            'order_id' => $orderOnlyA->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variantA->id,
            'product_id' => $productA->id,
            'product_name' => 'Product A',
            'variant_name' => 'Variant A',
            'sku' => 'SKU-A',
            'unit_price' => '100.00',
            'unit_discount' => '0.00',
            'tax_amount' => '10.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        // Vendor B tries to access orderOnlyA — should throw 404
        $reflection->invoke($controller, (int) $this->tenant->id, (int) $this->vendorB->id, (int) $orderOnlyA->id);
    }

    // -----------------------------------------------------------------
    // T019: Own-vendor access succeeds
    // -----------------------------------------------------------------

    public function test_own_vendor_access_succeeds(): void
    {
        $controller = $this->app->make(Vendor\OrderController::class);

        $reflection = new \ReflectionMethod($controller, 'ensureVendorOwnsOrderItems');
        $reflection->setAccessible(true);

        // Vendor A should be able to access the multi-vendor order
        // (it contains Vendor A's items)
        $result = $reflection->invoke(
            $controller,
            (int) $this->tenant->id,
            (int) $this->vendorA->id,
            (int) $this->multiVendorOrder->id,
        );

        // No exception means success
        $this->assertNull($result);
    }

    // -----------------------------------------------------------------
    // T017: whereOwnedByVendor scope filters correctly
    // -----------------------------------------------------------------

    public function test_where_owned_by_vendor_filters_correctly(): void
    {
        $repo = $this->app->make(OrderItemRepository::class);

        // Vendor A should see 1 item
        $queryA = OrderItem::query();
        $repo->whereOwnedByVendor($queryA, (int) $this->vendorA->id, (int) $this->tenant->id);
        $itemsA = $queryA->where('order_id', $this->multiVendorOrder->id)->get();
        $this->assertEquals(1, $itemsA->count());

        // Vendor B should see 1 item
        $queryB = OrderItem::query();
        $repo->whereOwnedByVendor($queryB, (int) $this->vendorB->id, (int) $this->tenant->id);
        $itemsB = $queryB->where('order_id', $this->multiVendorOrder->id)->get();
        $this->assertEquals(1, $itemsB->count());
    }

    // -----------------------------------------------------------------
    // T021: Vendor resource never contains email or phone
    // -----------------------------------------------------------------

    public function test_vendor_order_resource_never_contains_email_or_phone(): void
    {
        $order = $this->multiVendorOrder->load(['user', 'addresses', 'items']);
        $user = $order->user;
        $user->email = 'buyer@example.com';
        $user->phone = '+1234567890';
        $user->save();
        $order->refresh('user');

        $resource = new OrderResource($order);
        $data = $resource->toArray(request());

        // Assert no email key
        $this->assertArrayNotHasKey('email', $data);
        $this->assertArrayNotHasKey('buyer_email', $data);

        // Assert no phone key at the order level
        $this->assertArrayNotHasKey('phone', $data);
        $this->assertArrayNotHasKey('buyer_phone', $data);

        // Assert the shipping address resource also omits phone
        if (isset($data['shipping_address'])) {
            $this->assertArrayNotHasKey('phone', $data['shipping_address']);
        }
    }

    public function test_vendor_order_item_resource_has_no_pii_fields(): void
    {
        $item = $this->multiVendorOrder->items->first();
        $resource = new \Modules\Order\App\Http\Resources\Vendor\Order\OrderItemResource($item);
        $data = $resource->toArray(request());

        // Order items shouldn't have any PII fields
        $this->assertArrayNotHasKey('email', $data);
        $this->assertArrayNotHasKey('phone', $data);
        $this->assertArrayNotHasKey('buyer_name', $data);
    }
}
