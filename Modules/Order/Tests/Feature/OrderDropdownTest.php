<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * `GET /api/admin/v1/orders/list-dropdown` and
 * `GET /api/admin/v1/order-items/list-dropdown`.
 *
 * Two things matter beyond "it returns rows":
 *
 * 1. **No buyer PII in the output.** `OrderResource` embeds the customer; a
 *    picker must not. Searching *on* the buyer server-side is fine — returning
 *    them is not.
 * 2. **`order-items` is never unscoped.** `orderId` is `required`, so the
 *    endpoint cannot degenerate into a cross-tenant list of every order line
 *    on the platform.
 */
class OrderDropdownTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Currency $currency;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'ORD_DD_A',
            'email' => 'ord-dd-a@example.test',
            'phone' => '+5400000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'ORD_DD_B',
            'email' => 'ord-dd-b@example.test',
            'phone' => '+5400000002',
            'is_active' => 1,
        ]);

        $this->currency = Currency::factory()->usd()->create();

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'ord_dd_admin',
            'email' => 'ord.dd@example.test',
            'phone' => '5400000003',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);
    }

    // ─── orders/list-dropdown ───────────────────────────────────────────

    public function test_order_dropdown_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/orders/list-dropdown')->assertUnauthorized();
    }

    public function test_both_pickers_require_orders_show_before_validation(): void
    {
        $this->platformAdmin->role->update(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => []]);
        $this->actingAs($this->platformAdmin, 'admin-api');

        foreach (['orders', 'order-items'] as $entity) {
            $this->getJson("/api/admin/v1/{$entity}/list-dropdown")
                ->assertForbidden()->assertJsonPath('statusCode', 403);
        }
    }

    public function test_malformed_order_filters_are_rejected_instead_of_broadening_the_query(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api');
        $query = http_build_query([
            'tenantId' => [1, 2], 'vendorId' => -1, 'currencyId' => 'USD', 'userId' => 'any',
            'search' => ['buyer'], 'status' => 'lost', 'paymentStatus' => 'awaiting',
            'dateRange' => ['invalid', '2026-09-30'], 'page' => 0, 'per_page' => 'many',
        ]);

        $this->getJson('/api/admin/v1/orders/list-dropdown?'.$query)
            ->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['tenantId', 'vendorId', 'currencyId', 'userId', 'search',
                'status', 'paymentStatus', 'dateRange.0', 'page', 'per_page']);
    }

    public function test_commission_filters_and_buyer_search_keep_only_the_order_label(): void
    {
        $this->platformAdmin->role->update([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['orders.show'],
        ]);
        $vendor = Vendor::factory()->create();
        $buyer = User::factory()->create(['email' => 'picker-buyer@example.test']);
        $wanted = $this->makeOrder($this->tenantA->id, userId: $buyer->id);
        $wanted->update(['vendor_id' => $vendor->id]);
        $this->makeOrder($this->tenantA->id, userId: $buyer->id);
        $otherStore = $this->makeOrder($this->tenantB->id, userId: $buyer->id);
        $otherStore->update(['vendor_id' => $vendor->id]);
        $otherCurrency = $this->makeOrder($this->tenantA->id, userId: $buyer->id);
        $otherCurrency->update(['vendor_id' => $vendor->id, 'currency_id' => Currency::factory()->create(['code' => 'EUR'])->id]);
        $otherBuyer = $this->makeOrder($this->tenantA->id);
        $otherBuyer->update(['vendor_id' => $vendor->id]);
        $query = http_build_query([
            'tenantId' => $this->tenantA->id, 'vendorId' => $vendor->id,
            'currencyId' => $this->currency->id, 'search' => $buyer->email, 'per_page' => 100,
        ]);

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown?'.$query)->assertOk()
            ->assertJsonPath('data.pagination.per_page', 100)->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $wanted->id);
        $this->assertSame(['id', 'name'], array_keys($response->json('data.data.0')));
        $response->assertDontSee($buyer->email, false);
    }

    public function test_order_filters_accept_wire_names_and_dates_and_keep_descending_pagination(): void
    {
        $buyer = User::factory()->create();
        $first = $this->makeOrder($this->tenantA->id, userId: $buyer->id);
        $this->makeOrder($this->tenantB->id, userId: $buyer->id);
        $this->makeOrder($this->tenantA->id);
        $this->makeOrder($this->tenantA->id, userId: $buyer->id)->update(['status' => OrderStatus::CANCELLED]);
        $this->makeOrder($this->tenantA->id, userId: $buyer->id)->update(['payment_status' => PaymentStatus::FAILED]);
        $this->makeOrder($this->tenantA->id, userId: $buyer->id)
            ->forceFill(['created_at' => now()->subDays(3)])->save();
        $query = http_build_query([
            'userId' => $buyer->id, 'status' => 'pending', 'paymentStatus' => 'pending',
            'dateRange' => [now()->subDay()->toDateString(), now()->addDay()->toDateString()],
            'per_page' => 1, 'page' => 2,
        ]);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown?'.$query)
            ->assertOk()->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.data.0.id', $first->id);
    }

    public function test_order_dropdown_answers_the_standard_envelope(): void
    {
        $this->makeOrder($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown')
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 20)
            ->assertJsonStructure([
                'data' => [
                    'data' => [['id', 'name']],
                    'pagination' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
                ],
            ]);
    }

    /** `{order_number} — {grand_total} {currency_code}`, money verbatim. */
    public function test_order_dropdown_label_is_the_number_and_the_total(): void
    {
        $this->makeOrder($this->tenantA->id, orderNumber: '001-202601-00042', grandTotal: '115.00');

        $label = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown')
            ->assertOk()
            ->json('data.data.0.name');

        $this->assertStringContainsString('001-202601-00042', $label);
        $this->assertStringContainsString('115.00 USD', $label);
    }

    public function test_order_dropdown_never_returns_buyer_details(): void
    {
        $buyer = User::factory()->create();
        $this->makeOrder($this->tenantA->id, userId: $buyer->id);

        $row = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown')
            ->assertOk()
            ->json('data.data.0');

        $this->assertSame(['id', 'name'], array_keys($row));
    }

    public function test_order_dropdown_scopes_by_tenant(): void
    {
        $wanted = $this->makeOrder($this->tenantA->id);
        $other = $this->makeOrder($this->tenantB->id);

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown?tenantId='.$this->tenantA->id)
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_order_dropdown_searches_by_order_number(): void
    {
        $wanted = $this->makeOrder($this->tenantA->id, orderNumber: '001-202601-00777');
        $other = $this->makeOrder($this->tenantA->id, orderNumber: '001-202601-00888');

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown?search=00777')
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    /** The literal segment must not be swallowed by `orders/{id}`. */
    public function test_order_dropdown_route_wins_over_the_show_wildcard(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/orders/list-dropdown')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    // ─── order-items/list-dropdown ──────────────────────────────────────

    public function test_order_item_dropdown_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/order-items/list-dropdown?orderId=1')->assertUnauthorized();
    }

    /** Never a cross-order list: `orderId` is required. */
    public function test_order_item_dropdown_requires_an_order_id(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/order-items/list-dropdown')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['orderId']);
    }

    public function test_order_item_dropdown_returns_only_that_orders_lines(): void
    {
        $order = $this->makeOrder($this->tenantA->id);
        $otherOrder = $this->makeOrder($this->tenantB->id);

        $wanted = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenantA->id,
            'product_name' => 'Blue Mug',
            'variant_name' => 'Large',
            'sku' => 'SKU-MUG-1',
            'quantity' => 3,
        ]);
        $foreign = OrderItem::factory()->create([
            'order_id' => $otherOrder->id,
            'tenant_id' => $this->tenantB->id,
        ]);

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/order-items/list-dropdown?orderId='.$order->id)
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 50)
            ->assertJsonStructure([
                'data' => [
                    'data' => [['id', 'name', 'image_url']],
                    'pagination' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
                ],
            ]);

        $ids = $response->json('data.data.*.id');
        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($foreign->id, $ids);

        $label = $response->json('data.data.0.name');
        $this->assertStringContainsString('Blue Mug', $label);
        $this->assertStringContainsString('Large', $label);
        $this->assertStringContainsString('SKU SKU-MUG-1', $label);
        $this->assertStringContainsString('×3', $label);
    }

    public function test_order_item_dropdown_search_stays_inside_the_order(): void
    {
        $order = $this->makeOrder($this->tenantA->id);

        $wanted = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenantA->id,
            'product_name' => 'Ceramic Teapot',
        ]);
        $other = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenantA->id,
            'product_name' => 'Wooden Spoon',
        ]);

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/order-items/list-dropdown?orderId='.$order->id.'&search=Teapot')
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_items_must_belong_to_the_parent_tenant_even_when_order_id_matches(): void
    {
        $order = $this->makeOrder($this->tenantA->id);
        $valid = OrderItem::factory()->create([
            'order_id' => $order->id, 'tenant_id' => $order->tenant_id, 'sku' => 'MATCH-1',
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id, 'tenant_id' => $this->tenantB->id, 'sku' => 'MATCH-2',
        ]);
        $url = '/api/admin/v1/order-items/list-dropdown?orderId='.$order->id.'&search=MATCH&per_page=500';

        $response = $this->actingAs($this->platformAdmin, 'admin-api')->getJson($url)
            ->assertOk()->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonPath('data.data.*.id', [$valid->id]);
        $this->assertSame(['id', 'name', 'image_url'], array_keys($response->json('data.data.0')));
    }

    public function test_item_picker_rejects_invalid_scope_search_and_pagination(): void
    {
        $query = http_build_query(['orderId' => 0, 'search' => str_repeat('x', 256), 'page' => [2], 'per_page' => 'all']);
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/order-items/list-dropdown?'.$query)
            ->assertUnprocessable()->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['orderId', 'search', 'page', 'per_page']);
    }

    private int $sequence = 0;

    private function makeOrder(
        int $tenantId,
        ?string $orderNumber = null,
        string $grandTotal = '100.00',
        ?int $userId = null,
    ): Order {
        $this->sequence++;

        return Order::factory()->create([
            'tenant_id' => $tenantId,
            'user_id' => $userId ?? User::factory()->create()->id,
            'currency_id' => $this->currency->id,
            'grand_total' => $grandTotal,
            'order_number' => $orderNumber ?? '001-202601-'.str_pad((string) $this->sequence, 5, '0', STR_PAD_LEFT),
        ]);
    }
}
