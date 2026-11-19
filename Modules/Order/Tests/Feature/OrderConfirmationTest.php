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
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class OrderConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_confirmation_is_printable_and_scoped_to_the_tenant_and_order_read_permission(): void
    {
        config(['tenancy.enabled' => true]);
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $currency = Currency::factory()->usd()->create();
        $order = Order::factory()->create([
            'tenant_id' => $tenant->id, 'currency_id' => $currency->id, 'grand_total' => '35.00',
            'order_number' => 'ORD-OPERATIONS-001', 'notes' => 'hidden staff note',
        ]);
        OrderItem::factory()->create([
            'tenant_id' => $tenant->id, 'order_id' => $order->id, 'product_name' => 'Tagged <script>item</script>',
            'quantity' => 2,
        ]);
        OrderItem::factory()->create([
            'tenant_id' => $otherTenant->id, 'order_id' => $order->id, 'product_name' => 'other store item',
        ]);

        $path = '/api/tenant/v1/orders/'.$order->id.'/confirmation';
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs($this->staff($tenant), 'tenant-api')->getJson($path)->assertForbidden();
        $this->actingAs($this->staff($otherTenant, ['orders.show']), 'tenant-api')->getJson($path)->assertNotFound();
        $this->actingAs($this->staff($tenant, ['orders.show']), 'tenant-api')->get($path)->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="order-'.$order->id.'-confirmation.html"')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Operational order record')->assertSee($order->order_number)->assertSee('35.00 USD')
            ->assertSee('@media print')->assertSee('Tagged <script>item</script>')->assertDontSee('<script>', false)
            ->assertDontSee('hidden staff note')->assertDontSee('other store item');

        $order->update(['status' => OrderStatus::CANCELLED, 'payment_status' => PaymentStatus::FAILED]);
        $this->get($path, ['Accept-Language' => 'ar'])->assertOk()
            ->assertSee('تأكيد الطلب')->assertSee('dir="rtl"', false)->assertSee('ملغ');
        $this->assertDatabaseCount('invoice_number_sequences', 0);
    }

    public function test_only_authorized_platform_staff_can_read_order_confirmations(): void
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::factory()->usd()->create();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'currency_id' => $currency->id]);
        $path = '/api/admin/v1/orders/'.$order->id.'/confirmation';
        $this->getJson($path)->assertUnauthorized();

        $restricted = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => []]);
        $this->actingAs(Admin::factory()->create(['role_id' => $restricted->id]), 'admin-api')->getJson($path)->assertForbidden();

        $viewer = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $this->actingAs(Admin::factory()->create(['role_id' => $viewer->id]), 'admin-api')->get($path)
            ->assertOk()->assertSee($order->order_number);
        $this->getJson('/api/admin/v1/orders/99999999/confirmation')->assertNotFound();
    }

    private function staff(Tenant $tenant, array $permissions = []): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM, 'permissions' => $permissions,
        ]);

        return TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
    }
}
