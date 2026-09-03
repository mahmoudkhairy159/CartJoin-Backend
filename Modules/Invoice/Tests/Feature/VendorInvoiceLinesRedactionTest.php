<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Resources\Vendor\Invoice\BaseInvoiceResource;
use Modules\Invoice\App\Repositories\InvoiceRepository;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * T082 — dual-scoping (vendor_id + tenant_id) on the vendor invoice-lines
 * surface, and PII redaction: no email/phone anywhere in the vendor-facing
 * payload (REQ-078-013).
 */
class VendorInvoiceLinesRedactionTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    private InvoiceRepository $invoiceRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
        $this->invoiceRepository = app(InvoiceRepository::class);
    }

    public function test_vendor_sees_only_its_own_lines_of_a_multi_vendor_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorA->id]);
        $productB = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorB->id]);

        $order = $this->createPaidOrder('100.00');
        $this->createOrderItems($order, [
            ['line_total' => '60.00', 'product_id' => (int) $productA->id, 'vendor_id' => (int) $vendorA->id],
            ['line_total' => '40.00', 'product_id' => (int) $productB->id, 'vendor_id' => (int) $vendorB->id],
        ]);
        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-vred-001');

        $asVendorA = $this->invoiceRepository->findForVendor((int) $vendorA->id, $this->tenantId, (int) $invoice->id);
        $asVendorB = $this->invoiceRepository->findForVendor((int) $vendorB->id, $this->tenantId, (int) $invoice->id);

        $this->assertNotNull($asVendorA);
        $this->assertNotNull($asVendorB);

        // findForVendor() already eager-loads `items` scoped to the calling
        // vendor's own lines (InvoiceRepository::vendorScopedItemsRelation)
        // — re-loading here would defeat that and pull in the full,
        // cross-vendor set.
        $resourceA = (new BaseInvoiceResource($asVendorA))->toArray(request());
        $skusA = collect($resourceA['items'])->pluck('sku')->all();

        $this->assertSame([$this->skuOf($productA, $order)], $skusA);
    }

    public function test_vendor_response_never_contains_buyer_email_or_phone(): void
    {
        $vendorA = Vendor::factory()->create();
        $productA = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorA->id]);

        $order = $this->createPaidOrder('60.00');
        $this->createOrderItems($order, [
            ['line_total' => '60.00', 'product_id' => (int) $productA->id, 'vendor_id' => (int) $vendorA->id],
        ]);
        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-vred-002');
        $invoice->forceFill(['billing_snapshot' => array_merge($invoice->billing_snapshot ?? [], [
            'email' => 'buyer@example.com',
            'phone' => '+15551234567',
        ])])->save();

        $found = $this->invoiceRepository->findForVendor((int) $vendorA->id, $this->tenantId, (int) $invoice->id);
        $resource = (new BaseInvoiceResource($found))->toArray(request());

        $payload = json_encode($resource);

        $this->assertStringNotContainsString('buyer@example.com', $payload);
        $this->assertStringNotContainsString('+15551234567', $payload);
        $this->assertArrayNotHasKey('email', $resource['buyer']);
        $this->assertArrayNotHasKey('phone', $resource['buyer']);
    }

    public function test_vendor_from_another_tenant_workspace_cannot_see_the_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $productA = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorA->id]);

        $order = $this->createPaidOrder('60.00');
        $this->createOrderItems($order, [
            ['line_total' => '60.00', 'product_id' => (int) $productA->id, 'vendor_id' => (int) $vendorA->id],
        ]);
        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-vred-003');

        $otherTenant = Tenant::factory()->create();

        $found = $this->invoiceRepository->findForVendor((int) $vendorA->id, (int) $otherTenant->id, (int) $invoice->id);

        $this->assertNull($found);
    }

    private function skuOf(Product $product, Order $order): string
    {
        return OrderItem::where('order_id', $order->id)
            ->where('product_id', $product->id)
            ->value('sku');
    }
}
