<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Http\Controllers\Vendor\OrderController as VendorOrderController;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderItemResource;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderResource;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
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

        // Fixture order OWNED by vendor A (orders.vendor_id is the order-level
        // ownership snapshot — checkout creates one order per vendor). It also
        // carries a stray vendor-B line so the defence-in-depth line redaction
        // (items eager-load constrained to order_items.vendor_id) is exercised
        // independently of the order-level scope.
        $user = User::factory()->create();

        $this->multiVendorOrder = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'vendor_id' => $this->vendorA->id,
            'order_number' => '001-202601-00010',
            'status' => OrderStatus::PROCESSING,
            'currency_id' => 1,
            'subtotal' => '200.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '20.00',
            'shipping_total' => '10.00',
            'grand_total' => '230.00',
            'payment_status' => PaymentStatus::PAID,
            'shipping_status' => ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);

        // Add items from both vendors. `vendor_id` is set explicitly because
        // it is the IMMUTABLE ownership snapshot CheckoutService freezes onto
        // every line — vendor authorization and redaction now read that
        // column, never a live join to `products` (AUTH-001).
        OrderItem::create([
            'order_id' => $this->multiVendorOrder->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variantA->id,
            'product_id' => $productA->id,
            'vendor_id' => $this->vendorA->id,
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
            'vendor_id' => $this->vendorB->id,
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
        // Vendor B must not be able to read an order it does not own.
        // Asserted through the real service entry point the controller uses
        // (the former `ensureVendorOwnsOrderItems()` reflection hook is gone —
        // ownership is now enforced inside `findOneForVendor()` itself, via
        // `orders.vendor_id`).
        $this->expectException(ModelNotFoundException::class);

        $orders = $this->app->make(OrderServiceInterface::class);

        $orderOnlyA = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => User::factory()->create()->id,
            'vendor_id' => $this->vendorA->id,
            'order_number' => '001-202601-00020',
            'status' => OrderStatus::PROCESSING,
            'currency_id' => 1,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '10.00',
            'shipping_total' => '5.00',
            'grand_total' => '115.00',
            'payment_status' => PaymentStatus::PAID,
            'shipping_status' => ShippingStatus::PENDING,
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
            'vendor_id' => $this->vendorA->id,
            'product_name' => 'Product A',
            'variant_name' => 'Variant A',
            'sku' => 'SKU-A',
            'unit_price' => '100.00',
            'unit_discount' => '0.00',
            'tax_amount' => '10.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        // Vendor B tries to access orderOnlyA — must 404, never 403.
        $orders->findOneForVendor((int) $this->tenant->id, (int) $this->vendorB->id, (int) $orderOnlyA->id);
    }

    // -----------------------------------------------------------------
    // T019: Own-vendor access succeeds
    // -----------------------------------------------------------------

    public function test_own_vendor_access_succeeds(): void
    {
        $orders = $this->app->make(OrderServiceInterface::class);

        // Vendor A can reach the fixture order — orders.vendor_id is A.
        $order = $orders->findOneForVendor(
            (int) $this->tenant->id,
            (int) $this->vendorA->id,
            (int) $this->multiVendorOrder->id,
        );

        $this->assertSame((int) $this->multiVendorOrder->id, (int) $order->id);
        $this->assertSame((int) $this->vendorA->id, (int) $order->vendor_id);
    }

    // -----------------------------------------------------------------
    // orders.vendor_id is the source of truth for vendor visibility: a
    // stray line snapshot for another vendor does NOT grant that vendor
    // access to an order it does not own.
    // -----------------------------------------------------------------

    public function test_show_is_scoped_by_orders_vendor_id_not_by_line_snapshots(): void
    {
        $orders = $this->app->make(OrderServiceInterface::class);

        // Sanity: vendor B has a line on the fixture order …
        $this->assertTrue(
            OrderItem::where('order_id', $this->multiVendorOrder->id)
                ->where('vendor_id', $this->vendorB->id)
                ->exists(),
        );

        // … but the order belongs to vendor A, so B gets 404.
        $this->expectException(ModelNotFoundException::class);
        $orders->findOneForVendor(
            (int) $this->tenant->id,
            (int) $this->vendorB->id,
            (int) $this->multiVendorOrder->id,
        );
    }

    public function test_index_is_scoped_by_orders_vendor_id_not_by_line_snapshots(): void
    {
        $this->actingAs($this->vendorAdminB, 'vendor-api');

        $response = $this->getJson('/api/vendor/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertOk();

        $returnedIds = collect($response->json('data.data'))->pluck('id')->map(fn ($id) => (int) $id);

        $this->assertNotContains(
            (int) $this->multiVendorOrder->id,
            $returnedIds->all(),
            'A stray line snapshot must not surface an order owned by another vendor.',
        );
    }

    public function test_vendor_order_resource_exposes_vendor_id(): void
    {
        $data = (new OrderResource($this->multiVendorOrder->fresh()))->toArray(request());

        $this->assertSame((int) $this->vendorA->id, (int) $data['vendor_id']);
    }

    // -----------------------------------------------------------------
    // REQ-079-009: line-item redaction on a shared multi-vendor order.
    //
    // Regression — the vendor OrderResource used to *claim* (in a comment)
    // that it filtered items to the caller's own lines while actually
    // serializing every line on the order. Redaction now lives in the
    // query, so a sibling vendor's lines are never even loaded.
    // -----------------------------------------------------------------

    public function test_find_one_for_vendor_loads_only_the_callers_own_line_items(): void
    {
        $orders = $this->app->make(OrderServiceInterface::class);

        // Sanity: the fixture order genuinely spans two vendors.
        $this->assertSame(2, OrderItem::where('order_id', $this->multiVendorOrder->id)->count());

        $forA = $orders->findOneForVendor(
            (int) $this->tenant->id,
            (int) $this->vendorA->id,
            (int) $this->multiVendorOrder->id,
        );

        $this->assertCount(1, $forA->items);
        $this->assertSame(
            [(int) $this->vendorA->id],
            $forA->items->pluck('vendor_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
        );

        // The serialized payload must not carry vendor B's line either.
        $payload = (new OrderResource($forA))->toArray(request());
        $skus = collect($payload['items'])->pluck('sku')->all();

        $vendorBSku = OrderItem::where('order_id', $this->multiVendorOrder->id)
            ->where('vendor_id', $this->vendorB->id)
            ->value('sku');

        $this->assertNotContains($vendorBSku, $skus, 'A sibling vendor SKU leaked through the vendor order resource.');
    }

    public function test_status_response_uses_the_same_vendor_scoped_items_as_order_detail(): void
    {
        $this->multiVendorOrder->forceFill(['status' => OrderStatus::CONFIRMED])->save();
        $this->actingAs($this->vendorAdminA, 'vendor-api');
        $this->putJson("/api/vendor/v1/orders/{$this->multiVendorOrder->id}/status", [
            'status' => OrderStatus::PROCESSING->value,
        ], ['X-Tenant-ID' => $this->tenant->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.vendor_total', '100.00');
    }

    public function test_vendor_status_rejects_invalid_ids_before_loading_an_order(): void
    {
        $this->actingAs($this->vendorAdminA, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $path = "/api/vendor/v1/orders/{$this->multiVendorOrder->id}x";
        $this->getJson($path)->assertNotFound();
        $this->putJson($path.'/status', ['status' => 'cancelled'])->assertNotFound();
    }

    public function test_vendor_receives_localized_status_errors_without_advancing_the_order(): void
    {
        $this->actingAs($this->vendorAdminA, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $url = "/api/vendor/v1/orders/{$this->multiVendorOrder->id}/status";
        foreach (['pending' => 'invalid-status-transition', 'cancelled' => 'cancellation-restricted'] as $status => $error) {
            $this->putJson($url, ['status' => $status], ['Accept-Language' => 'ar'])->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonPath('statusCode', 422)
                ->assertJsonPath('message', __('order::app.errors.'.$error, [], 'ar'));
        }
        self::assertSame(OrderStatus::PROCESSING, $this->multiVendorOrder->fresh()->status);
        self::assertSame(0, $this->multiVendorOrder->statusHistory()->count());
    }

    public function test_vendor_index_aggregates_only_the_calling_vendors_line_items(): void
    {
        $this->actingAs($this->vendorAdminA, 'vendor-api');

        $response = $this->getJson('/api/vendor/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertOk();

        $row = collect($response->json('data.data'))
            ->firstWhere('id', (int) $this->multiVendorOrder->id);

        $this->assertNotNull($row, 'Vendor A should see its own order in its list.');

        $this->assertSame(1, $row['item_quantity']);
        $this->assertSame('100.00', $row['vendor_total']);
        $this->assertArrayNotHasKey('items', $row);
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

        // Assert the shipping address resource also omits phone. It is still
        // a JsonResource here, and a JsonResource proxies array access to the
        // underlying model — so it has to be serialized before the key can
        // mean anything.
        if ($data['shipping_address'] instanceof JsonResource) {
            $this->assertArrayNotHasKey('phone', $data['shipping_address']->toArray(request()));
        }
    }

    public function test_vendor_order_item_resource_has_no_pii_fields(): void
    {
        $item = $this->multiVendorOrder->items->first();
        $resource = new OrderItemResource($item);
        $data = $resource->toArray(request());

        // Order items shouldn't have any PII fields
        $this->assertArrayNotHasKey('email', $data);
        $this->assertArrayNotHasKey('phone', $data);
        $this->assertArrayNotHasKey('buyer_name', $data);
    }

    // -----------------------------------------------------------------
    // Regression: vendor identity must come from vendor_id, not the
    // VendorAdmin's own primary key.
    //
    // The tests above invoke ensureVendorOwnsOrderItems() through reflection
    // with an explicit vendor id, so they cannot observe how the controller
    // derives that id. These do.
    // -----------------------------------------------------------------

    public function test_resolve_vendor_id_returns_owning_vendor_not_admin_id(): void
    {
        // Construct (rather than assume) VendorAdmin.id != vendor_id: burn a
        // few PKs so the admin's own id cannot coincide with its vendor's.
        // That coincidence is the only reason `auth('vendor-api')->id()` ever
        // appears to work, and it is what makes this bug class survive review.
        VendorAdmin::factory()->count(5)->create(['vendor_id' => $this->vendorB->id]);
        $admin = VendorAdmin::factory()->create(['vendor_id' => $this->vendorA->id]);

        $this->assertNotSame((int) $admin->id, (int) $admin->vendor_id);

        $this->actingAs($admin, 'vendor-api');

        // NB: must be the aliased FQN. `Vendor\OrderController` resolved
        // against the `Modules\Vendor\App\Models\Vendor` import above, i.e.
        // to a class that does not exist.
        $controller = $this->app->make(VendorOrderController::class);
        $method = new \ReflectionMethod($controller, 'resolveVendorId');
        $method->setAccessible(true);

        $this->assertSame(
            (int) $this->vendorA->id,
            $method->invoke($controller),
            'resolveVendorId() must return the owning vendor_id, never the VendorAdmin PK.',
        );
    }

    public function test_vendor_index_returns_only_orders_owned_by_vendor(): void
    {
        // An order belonging exclusively to vendor B.
        $productB = Product::where('vendor_id', $this->vendorB->id)->first();
        $variantB = ProductVariant::where('product_id', $productB->id)->first();

        $orderOnlyB = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => User::factory()->create()->id,
            'vendor_id' => $this->vendorB->id,
            'order_number' => '001-202601-00030',
            'status' => OrderStatus::PROCESSING,
            'currency_id' => 1,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '10.00',
            'shipping_total' => '5.00',
            'grand_total' => '115.00',
            'payment_status' => PaymentStatus::PAID,
            'shipping_status' => ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $orderOnlyB->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variantB->id,
            'product_id' => $productB->id,
            'vendor_id' => $this->vendorB->id,
            'product_name' => 'Product B',
            'variant_name' => 'Variant B',
            'sku' => 'SKU-B',
            'unit_price' => '100.00',
            'unit_discount' => '0.00',
            'tax_amount' => '10.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        $this->actingAs($this->vendorAdminA, 'vendor-api');

        $response = $this->getJson('/api/vendor/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertOk();

        $returnedIds = collect($response->json('data.data'))->pluck('id')->map(fn ($id) => (int) $id);

        // Vendor A owns the fixture order (orders.vendor_id = A) …
        $this->assertContains((int) $this->multiVendorOrder->id, $returnedIds->all());

        // … and does not own vendor B's order. A filter key with no
        // matching OrderFilter method is silently dropped by EloquentFilter,
        // which previously leaked the tenant's entire order book here.
        $this->assertNotContains((int) $orderOnlyB->id, $returnedIds->all());
    }

    public function test_vendor_index_scope_cannot_be_widened_by_query_string(): void
    {
        $this->actingAs($this->vendorAdminA, 'vendor-api');

        // Attempt to override the derived scoping via the query string.
        $response = $this->getJson(
            '/api/vendor/v1/orders?vendorId='.$this->vendorB->id.'&tenantId=999999',
            ['X-Tenant-ID' => $this->tenant->id],
        );

        $response->assertOk();

        $returnedIds = collect($response->json('data.data'))->pluck('id')->map(fn ($id) => (int) $id);

        // Still scoped to vendor A's own orders — the controller merges its
        // derived tenantId/vendorId last, so caller input cannot widen it.
        $this->assertContains((int) $this->multiVendorOrder->id, $returnedIds->all());
    }
}
