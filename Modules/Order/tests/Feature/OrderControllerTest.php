<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class OrderControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create();

        $this->order = Order::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'order_number' => '001-202601-00001',
            'status' => OrderStatus::PENDING,
            'currency_id' => 1,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '10.00',
            'shipping_total' => '5.00',
            'grand_total' => '115.00',
            'payment_status' => PaymentStatus::PENDING,
            'shipping_status' => ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);
    }

    // -----------------------------------------------------------------
    // Unauthenticated requests return 401
    // -----------------------------------------------------------------

    public function test_user_list_orders_requires_authentication(): void
    {
        $response = $this->getJson('/api/user/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertUnauthorized();
    }

    public function test_tenant_list_orders_requires_authentication(): void
    {
        $response = $this->getJson('/api/tenant/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertUnauthorized();
    }

    public function test_admin_list_orders_requires_authentication(): void
    {
        $response = $this->getJson('/api/admin/v1/orders');

        $response->assertUnauthorized();
    }

    public function test_vendor_list_orders_requires_authentication(): void
    {
        $response = $this->getJson('/api/vendor/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertUnauthorized();
    }

    // -----------------------------------------------------------------
    // Cross-tenant access returns 404 (not 403)
    // -----------------------------------------------------------------

    public function test_user_cannot_see_other_users_orders(): void
    {
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser, 'user-api');

        $response = $this->getJson("/api/user/v1/orders/{$this->order->id}", [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertNotFound();
    }

    // -----------------------------------------------------------------
    // Checkout requires Idempotency-Key header
    // -----------------------------------------------------------------

    public function test_checkout_requires_idempotency_key_header(): void
    {
        $this->actingAs($this->user, 'user-api');

        $response = $this->postJson('/api/user/v1/checkout', [
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'country' => 'EG',
            ],
        ], [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.idempotency_key', ['Idempotency-Key header is required.']);
    }
}
