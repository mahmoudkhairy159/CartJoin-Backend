<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Admin\App\Models\Admin;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Resources\Admin\Invoice\InvoiceResource as AdminInvoiceResource;
use Modules\Invoice\App\Http\Resources\Tenant\Invoice\InvoiceResource as TenantInvoiceResource;
use Modules\Invoice\App\Jobs\ExportInvoicesJob;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Http\Resources\Admin\Order\OrderResource as AdminOrderResource;
use Modules\Order\App\Http\Resources\Tenant\Order\OrderResource as TenantOrderResource;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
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

    public function test_staff_invoice_filters_match_the_tenant_export_and_reject_invalid_queries(): void
    {
        Queue::fake();
        $order = $this->createPaidOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);
        $invoice = $this->invoices->finalize($this->invoices->issueForOrders([$order->fresh()], $order->user_id, 'filter-invoice'));
        $role = TenantRole::create([
            'tenant_id' => $this->tenantId,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['invoices.show', 'invoices.export'],
        ]);
        $this->actingAs(TenantAdmin::factory()->forTenant($this->tenantId)->create(['role_id' => $role->id]), 'tenant-api');
        $url = '/api/tenant/v1/invoices';
        $day = $invoice->issued_at->toDateString();
        $filters = ['issuedAtRange' => [$day, $day], 'series' => 'standard', 'userId' => (string) $order->user_id];
        $query = http_build_query([...$filters, 'page' => 1, 'ignored' => 'discard']);
        $this->getJson($url.'?'.$query)->assertOk()->assertJsonPath('data.data.0.id', $invoice->id);
        $this->getJson($url.'?series=credit_note')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($url.'?userId='.($order->user_id + 1))->assertOk()->assertJsonCount(0, 'data.data');
        foreach ([$url, $url.'/export'] as $path) {
            $this->getJson($path.'?search[]=x&series=invalid&status=999&userId=-1')
                ->assertUnprocessable()->assertJsonValidationErrors(['search', 'series', 'status', 'userId']);
        }
        Queue::assertNotPushed(ExportInvoicesJob::class);
        $this->getJson($url.'/export?'.$query)->assertOk();
        Queue::assertPushed(ExportInvoicesJob::class, fn ($job) => $job->tenantId === $this->tenantId && $job->filters == $filters);

        $this->actingAs(Admin::factory()->withPermissions(['invoices.show'])->create(), 'admin-api');
        $this->getJson('/api/admin/v1/invoices?tenantId='.$this->tenantId)->assertOk()->assertJsonPath('data.data.0.id', $invoice->id);
        $this->getJson('/api/admin/v1/invoices?tenantId=-2&issuedAtRange[]=invalid&per_page[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['tenantId', 'issuedAtRange', 'per_page']);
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
        [$itemA] = $this->createOrderItems($orderA, [['line_total' => '60.00', 'vendor_id' => 1]]);

        $orderB = $this->createPaidOrder('40.00', (int) $orderA->user_id);
        $this->createOrderItems($orderB, [['line_total' => '40.00', 'vendor_id' => 2]]);

        $invoice = $this->invoices->issueForOrders(
            [$orderA->fresh(), $orderB->fresh()],
            (int) $orderA->user_id,
            'idem-xlink-002',
        )->fresh(['items.translations', 'orders']);

        $tenantPayload = (new TenantInvoiceResource($invoice))->toArray(request());
        $this->assertCount(2, $tenantPayload['orders']);
        $orderNumbers = collect($tenantPayload['orders'])->pluck('order_number')->all();
        $this->assertContains($orderA->fresh()->order_number, $orderNumbers);
        $this->assertContains($orderB->fresh()->order_number, $orderNumbers);
        $grandTotals = collect($tenantPayload['orders'])->pluck('grand_total')->sort()->values()->all();
        $this->assertSame(['40.00', '60.00'], $grandTotals);

        $adminPayload = (new AdminInvoiceResource($invoice))->toArray(request());
        $this->assertCount(2, $adminPayload['orders']);

        $role = TenantRole::create([
            'tenant_id' => $this->tenantId,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['invoices.show'],
        ]);
        $tenantAdmin = TenantAdmin::factory()->forTenant($this->tenantId)->create(['role_id' => $role->id]);
        $this->actingAs($tenantAdmin, 'tenant-api')->getJson('/api/tenant/v1/invoices/'.$invoice->id)
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonFragment(['name' => $itemA->product_name]);

        $admin = Admin::factory()->withPermissions(['invoices.show'])->create();
        $this->actingAs($admin, 'admin-api')->getJson('/api/admin/v1/invoices/'.$invoice->id)
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonFragment(['name' => $itemA->product_name]);
    }
}
