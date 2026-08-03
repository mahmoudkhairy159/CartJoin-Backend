<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\Order\App\Services\OrderService;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

class OrderStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    protected Order $order;
    protected Tenant $tenant;
    protected User $user;
    protected TenantAdmin $tenantAdmin;
    protected Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create();
        $this->tenantAdmin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->admin = Admin::factory()->create();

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
            'payment_status' => \Modules\Order\App\Enums\PaymentStatus::PENDING,
            'shipping_status' => \Modules\Order\App\Enums\ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);
    }

    // -----------------------------------------------------------------
    // All allowed transitions
    // -----------------------------------------------------------------

    public function test_pending_to_confirmed(): void
    {
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CONFIRMED, $result->status);
        $this->assertStatusHistoryWritten(OrderStatus::PENDING, OrderStatus::CONFIRMED);
    }

    public function test_pending_to_cancelled(): void
    {
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->user, 'Changed mind');

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
        $this->assertStatusHistoryWritten(OrderStatus::PENDING, OrderStatus::CANCELLED, 'Changed mind');
    }

    public function test_confirmed_to_processing(): void
    {
        $this->order->update(['status' => OrderStatus::CONFIRMED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::PROCESSING, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::PROCESSING, $result->status);
    }

    public function test_confirmed_to_cancelled(): void
    {
        $this->order->update(['status' => OrderStatus::CONFIRMED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    public function test_processing_to_shipped(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::SHIPPED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::SHIPPED, $result->status);
    }

    public function test_processing_to_cancelled_by_tenant_admin(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    public function test_shipped_to_delivered(): void
    {
        $this->order->update(['status' => OrderStatus::SHIPPED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::DELIVERED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::DELIVERED, $result->status);
    }

    public function test_delivered_to_refund_requested(): void
    {
        $this->order->update(['status' => OrderStatus::DELIVERED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::REFUND_REQUESTED, $this->user);

        $this->assertEquals(OrderStatus::REFUND_REQUESTED, $result->status);
    }

    public function test_refund_requested_to_refunded(): void
    {
        $this->order->update(['status' => OrderStatus::REFUND_REQUESTED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::REFUNDED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::REFUNDED, $result->status);
    }

    public function test_refund_requested_to_confirmed(): void
    {
        $this->order->update(['status' => OrderStatus::REFUND_REQUESTED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CONFIRMED, $result->status);
    }

    // -----------------------------------------------------------------
    // Disallowed transitions
    // -----------------------------------------------------------------

    public function test_pending_to_shipped_is_rejected(): void
    {
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::SHIPPED, $this->tenantAdmin);
    }

    public function test_processing_to_delivered_is_rejected(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::DELIVERED, $this->tenantAdmin);
    }

    public function test_cancelled_to_confirmed_is_rejected(): void
    {
        $this->order->update(['status' => OrderStatus::CANCELLED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);
    }

    public function test_delivered_to_cancelled_is_rejected(): void
    {
        $this->order->update(['status' => OrderStatus::DELIVERED]);
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);
    }

    // -----------------------------------------------------------------
    // Actor restriction: Vendor Admin cannot cancel at processing
    // -----------------------------------------------------------------

    public function test_vendor_admin_cannot_cancel_at_processing(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);

        $vendorAdmin = VendorAdmin::factory()->create();
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $this->expectExceptionMessage('Only a Tenant Admin may cancel an order in this status.');

        $service->updateStatus($this->order, OrderStatus::CANCELLED, $vendorAdmin);
    }

    public function test_vendor_admin_can_cancel_at_pending(): void
    {
        $vendorAdmin = VendorAdmin::factory()->create();
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        // Vendor Admin can cancel at pending (no admin restriction)
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $vendorAdmin);
        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    public function test_vendor_admin_can_cancel_at_confirmed(): void
    {
        $this->order->update(['status' => OrderStatus::CONFIRMED]);

        $vendorAdmin = VendorAdmin::factory()->create();
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $vendorAdmin);
        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    // -----------------------------------------------------------------
    // Status history is written on every transition
    // -----------------------------------------------------------------

    public function test_status_history_written_on_every_transition(): void
    {
        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);

        $this->assertEquals(0, $this->order->statusHistory()->count());

        $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin, 'Test comment');

        $this->assertEquals(1, $this->order->refresh()->statusHistory()->count());

        $history = $this->order->statusHistory()->first();
        $this->assertEquals('pending', $history->from_status);
        $this->assertEquals('confirmed', $history->to_status);
        $this->assertEquals('Test comment', $history->comment);
        $this->assertNotNull($history->changed_by_id);
        $this->assertNotNull($history->changed_by_type);
        $this->assertNotNull($history->created_at);
    }

    // -----------------------------------------------------------------
    // No total mutation through status transitions
    // -----------------------------------------------------------------

    public function test_update_status_does_not_change_totals(): void
    {
        $originalGrandTotal = (string) $this->order->grand_total;
        $originalSubtotal = (string) $this->order->subtotal;

        $service = $this->app->make(\Modules\Order\App\Contracts\OrderServiceInterface::class);
        $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);

        $this->order->refresh();
        $this->assertEquals($originalGrandTotal, (string) $this->order->grand_total);
        $this->assertEquals($originalSubtotal, (string) $this->order->subtotal);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    protected function assertStatusHistoryWritten(
        OrderStatus $from,
        OrderStatus $to,
        ?string $comment = null,
    ): void {
        $history = OrderStatusHistory::where('order_id', $this->order->id)->first();
        $this->assertNotNull($history);
        $this->assertEquals($from->value, $history->from_status);
        $this->assertEquals($to->value, $history->to_status);
        if ($comment !== null) {
            $this->assertEquals($comment, $history->comment);
        }
    }
}
