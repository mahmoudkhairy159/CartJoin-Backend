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

/**
 * Guard coverage for the Order module's remaining API surfaces.
 *
 * 079-multi-vendor-checkout removed the buyer's Order read/cancel endpoints
 * (REQ-079-008) — see UserOrderRoutesRemovedTest for the route-table
 * assertion. Checkout itself has since moved to Modules/Invoice along with
 * CheckoutService, so its HTTP contract now lives in
 * Modules\Invoice\Tests\Feature\CheckoutControllerTest. What remains here is
 * the tenant / admin / vendor Order surface, which is authenticated-only.
 */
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
}
