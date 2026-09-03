<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Resources\Admin\Invoice\InvoiceResource as AdminInvoiceResource;
use Modules\Invoice\App\Http\Resources\Tenant\Invoice\InvoiceResource as TenantInvoiceResource;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Http\Resources\Admin\Order\OrderResource as AdminOrderResource;
use Modules\Order\App\Http\Resources\Tenant\Order\OrderResource as TenantOrderResource;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, REQ-079-010: Tenant/Admin order responses
 * cross-reference their parent invoice, and invoice responses list all
 * child orders with per-vendor totals.
 */
class InvoiceOrderCrossLinksTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
    }

    public function test_tenant_and_admin_order_resources_include_the_parent_invoice_number(): void
    {
        $order = $this->createPaidOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);
        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-xlink-001');

        $order = $order->fresh()->load('invoice');

        $tenantPayload = (new TenantOrderResource($order))->toArray(request());
        $this->assertSame($invoice->id, $tenantPayload['invoice_id']);
        $this->assertSame($invoice->invoice_number, $tenantPayload['invoice_number']);

        $adminPayload = (new AdminOrderResource($order))->toArray(request());
        $this->assertSame($invoice->id, $adminPayload['invoice_id']);
        $this->assertSame($invoice->invoice_number, $adminPayload['invoice_number']);
    }

    public function test_tenant_and_admin_invoice_resources_list_all_child_orders_with_per_vendor_totals(): void
    {
        $orderA = $this->createPaidOrder('60.00');
        $this->createOrderItems($orderA, [['line_total' => '60.00', 'vendor_id' => 1]]);

        $orderB = $this->createPaidOrder('40.00', (int) $orderA->user_id);
        $this->createOrderItems($orderB, [['line_total' => '40.00', 'vendor_id' => 2]]);

        $invoice = $this->invoices->issueForOrders(
            [$orderA->fresh(), $orderB->fresh()],
            (int) $orderA->user_id,
            'idem-xlink-002',
        )->fresh(['items', 'orders']);

        $tenantPayload = (new TenantInvoiceResource($invoice))->toArray(request());
        $this->assertCount(2, $tenantPayload['orders']);
        $orderNumbers = collect($tenantPayload['orders'])->pluck('order_number')->all();
        $this->assertContains($orderA->fresh()->order_number, $orderNumbers);
        $this->assertContains($orderB->fresh()->order_number, $orderNumbers);
        $grandTotals = collect($tenantPayload['orders'])->pluck('grand_total')->sort()->values()->all();
        $this->assertSame(['40.00', '60.00'], $grandTotals);

        $adminPayload = (new AdminInvoiceResource($invoice))->toArray(request());
        $this->assertCount(2, $adminPayload['orders']);
    }
}
