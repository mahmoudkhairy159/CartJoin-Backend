<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Http\Resources\Admin\Order\OrderResource as AdminOrderResource;
use Modules\Order\App\Http\Resources\Tenant\Order\OrderResource as TenantOrderResource;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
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

        $this->order = Order::factory()->create([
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

    // -----------------------------------------------------------------
    // orders.vendor_id: admin / tenant resources expose the owning vendor
    // -----------------------------------------------------------------

    public function test_admin_and_tenant_order_resources_expose_vendor_id_and_vendor(): void
    {
        $vendor = Vendor::factory()->create();
        $this->order->forceFill(['vendor_id' => $vendor->id])->save();

        $order = Order::with('vendor')->findOrFail($this->order->id);

        foreach ([new AdminOrderResource($order), new TenantOrderResource($order)] as $resource) {
            $data = $resource->toArray(request());

            $this->assertSame((int) $vendor->id, (int) $data['vendor_id']);
            $this->assertSame((int) $vendor->id, (int) $data['vendor']['id']);
            $this->assertArrayHasKey('name', $data['vendor']);
            $this->assertArrayHasKey('slug', $data['vendor']);
        }
    }

    public function test_tenant_show_keeps_invoice_numbers_scoped_and_out_of_transition_reads(): void
    {
        $tenantId = (int) $this->tenant->id;
        $orders = app(OrderServiceInterface::class);
        $invoices = [];
        foreach ([$tenantId, Tenant::factory()->create()->id] as $ownerId) {
            $invoices[$ownerId] = Invoice::create([
                'tenant_id' => $ownerId, 'user_id' => $this->user->id, 'currency_id' => 1,
                'invoice_number' => 'INV-'.$ownerId, 'series' => 'standard', 'idempotency_key' => 'inv-'.$ownerId,
                'subtotal' => '115.00', 'discount_total' => '0.00', 'tax_total' => '0.00',
                'shipping_total' => '0.00', 'grand_total' => '115.00', 'tax_rate' => '0.00',
                'status' => InvoiceStatus::ISSUED, 'issued_at' => now(),
            ]);
        }

        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        foreach ($invoices as $ownerId => $invoice) {
            $this->order->update(['invoice_id' => $invoice->id]);
            $action = $orders->findOneForTenant($tenantId, $this->order->id);
            self::assertFalse($action->relationLoaded('invoice'));
            $result = app(OrderRepositoryInterface::class)->withTenantInvoiceId($action);
            $write = (new TenantOrderResource($result))->resolve();
            self::assertArrayNotHasKey('invoice_number', $write);
            self::assertSame($ownerId === $tenantId ? $invoice->id : null, $write['invoice_id']);
            $detail = $orders->tenantDetail($tenantId, $this->order->id);
            $payload = (new TenantOrderResource($detail))->resolve();
            self::assertArrayHasKey('invoice_number', $payload);
            self::assertSame($ownerId === $tenantId ? $invoice->id : null, $payload['invoice_id']);
            self::assertSame($ownerId === $tenantId ? 'INV-'.$tenantId : null, $payload['invoice_number']);
            foreach (['user', 'vendor', 'items', 'addresses', 'statusHistory', 'notes'] as $relation) {
                self::assertTrue($detail->relationLoaded($relation));
                self::assertTrue($action->relationLoaded($relation));
            }
        }
    }

    public function test_tenant_order_detail_cannot_bypass_staff_branch_restrictions(): void
    {
        $staff = $this->createStub(BranchStaffAccessInterface::class);
        $staff->method('currentBranchIds')->willReturn([]);
        $this->app->instance(BranchStaffAccessInterface::class, $staff);

        $this->expectException(ModelNotFoundException::class);
        app(OrderServiceInterface::class)->tenantDetail($this->tenant->id, $this->order->id);
    }

    public function test_tenant_owned_order_serializes_null_vendor(): void
    {
        $order = Order::with('vendor')->findOrFail($this->order->id);

        $data = (new AdminOrderResource($order))->toArray(request());

        $this->assertNull($data['vendor_id']);
        $this->assertNull($data['vendor']);
    }

    public function test_tenant_order_resource_serializes_the_notes_relation_separately_from_legacy_text(): void
    {
        $this->order->update(['notes' => 'Leave the package at reception.']);
        $note = $this->order->notes()->create([
            'tenant_id' => $this->tenant->id,
            'body' => 'Confirmed delivery instructions.',
            'is_internal' => 1,
        ]);

        $resource = new TenantOrderResource($this->order->load('notes'));
        $data = json_decode($resource->toJson(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Leave the package at reception.', $data['legacy_note']);
        $this->assertCount(1, $data['notes']);
        $this->assertSame($note->id, $data['notes'][0]['id']);
        $this->assertSame('Confirmed delivery instructions.', $data['notes'][0]['body']);
    }

    public function test_vendor_relation_round_trips_both_directions(): void
    {
        $vendor = Vendor::factory()->create();
        $this->order->forceFill(['vendor_id' => $vendor->id])->save();

        $this->assertSame((int) $vendor->id, (int) $this->order->fresh()->vendor->id);
        $this->assertTrue($vendor->orders()->whereKey($this->order->id)->exists());
    }
}
