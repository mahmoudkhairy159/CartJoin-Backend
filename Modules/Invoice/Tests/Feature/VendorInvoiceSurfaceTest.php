<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Resources\Vendor\Invoice\BaseInvoiceResource;
use Modules\Invoice\App\Http\Resources\Vendor\Invoice\InvoiceResource;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Repositories\InvoiceRepository;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Models\Order;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

/**
 * V1/V2/V3 — the vendor invoice surface.
 *
 *  - V1: `listForVendor` accepted `$filters` and dropped it on the floor
 *    (`->latest()` hardcoded), so InvoiceFilter's search/status/issuedAtRange
 *    never reached the query and the list's filter UI was inert.
 *  - V2: there was no vendor detail read, even though `findForVendor` already
 *    existed and was correct.
 *  - V3: the vendor resource carried no totals, no stable line key, no
 *    order link and no currency.
 *
 * Exercised at the repository/resource seam, matching
 * VendorInvoiceLinesRedactionTest — the vendor-scoped eager loads are the
 * thing under test, and an HTTP round trip would re-load them unscoped.
 */
class VendorInvoiceSurfaceTest extends TestCase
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

    // ─── V1: the list's filters actually reach the query ────────────────────

    public function test_list_for_vendor_applies_the_search_filter(): void
    {
        $vendor = Vendor::factory()->create();

        $wanted = $this->invoices->finalize($this->issueSingleVendorInvoice($vendor, '60.00', 'idem-vsurf-001'));
        $other = $this->invoices->finalize($this->issueSingleVendorInvoice($vendor, '30.00', 'idem-vsurf-002'));

        $page = $this->invoiceRepository->listForVendor(
            (int) $vendor->id,
            $this->tenantId,
            ['search' => $wanted->invoice_number],
        );

        $this->assertSame(1, $page->total());
        $this->assertSame((int) $wanted->id, (int) $page->items()[0]->id);
        $this->assertNotSame((int) $other->id, (int) $page->items()[0]->id);
    }

    public function test_vendor_invoice_search_accepts_only_own_references_and_valid_filters(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->invoices->finalize($this->issueSingleVendorInvoice($vendor, '60.00', 'internal-checkout-only'));
        $order = $invoice->orders()->sole();
        $day = $invoice->issued_at->toDateString();
        DB::table('tenant_vendors')->insert([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
        $this->actingAs(VendorAdmin::factory()->forVendor($vendor->id)->create(), 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $list = fn (array $filters) => $this->getJson('/api/vendor/v1/invoices?'.http_build_query($filters));

        foreach ([$invoice->invoice_number, $order->order_number] as $reference) {
            $list(['search' => $reference, 'status' => $invoice->status->value, 'issuedAtRange' => [$day, $day]])
                ->assertOk()->assertJsonPath('data.pagination.total', 1)
                ->assertJsonPath('data.data.0.order_id', $order->id)
                ->assertJsonMissingPath('data.data.0.buyer.email');
        }
        foreach ([$order->user->email, $order->user->name, 'internal-checkout-only'] as $term) {
            $list(['search' => $term])->assertOk()->assertJsonPath('data.pagination.total', 0);
        }
        $list(['issued_at_range' => ['2001-01-01', '2001-01-02']])->assertOk()->assertJsonPath('data.pagination.total', 0);
        $list(['status' => 999, 'search' => ['x'], 'issuedAtRange' => ['bad', 'date']])
            ->assertUnprocessable()->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['status', 'search', 'issuedAtRange.0', 'issuedAtRange.1']);
        $list(['issuedAtRange' => ['2026-06-10', '2026-06-01']])->assertUnprocessable()
            ->assertJsonValidationErrors(['issuedAtRange.1']);
    }

    public function test_list_for_vendor_applies_the_status_filter(): void
    {
        $vendor = Vendor::factory()->create();

        $paid = $this->issueSingleVendorInvoice($vendor, '60.00', 'idem-vsurf-003');
        $this->markInvoicePaid($paid);
        $this->issueSingleVendorInvoice($vendor, '30.00', 'idem-vsurf-004');

        $page = $this->invoiceRepository->listForVendor(
            (int) $vendor->id,
            $this->tenantId,
            ['status' => $paid->fresh()->status->value],
        );

        $this->assertSame(1, $page->total());
        $this->assertSame((int) $paid->id, (int) $page->items()[0]->id);
    }

    public function test_filtering_never_widens_the_vendor_or_tenant_scope(): void
    {
        $mine = Vendor::factory()->create();
        $theirs = Vendor::factory()->create();

        $this->issueSingleVendorInvoice($theirs, '99.00', 'idem-vsurf-005');

        // A hostile `?tenantId=` can only AND with the scope already on the
        // builder, so it narrows — it can never reach another vendor's rows.
        $page = $this->invoiceRepository->listForVendor(
            (int) $mine->id,
            $this->tenantId,
            ['tenantId' => $this->tenantId],
        );

        $this->assertSame(0, $page->total());
    }

    public function test_list_for_vendor_still_scopes_items_to_the_calling_vendor(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorA->id]);
        $productB = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorB->id]);

        $order = $this->createPaidOrder('100.00', null, (int) $vendorA->id);
        $this->createOrderItems($order, [
            ['line_total' => '60.00', 'product_id' => (int) $productA->id, 'vendor_id' => (int) $vendorA->id],
            ['line_total' => '40.00', 'product_id' => (int) $productB->id, 'vendor_id' => (int) $vendorB->id],
        ]);
        $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-vsurf-006');

        $page = $this->invoiceRepository->listForVendor((int) $vendorA->id, $this->tenantId, []);

        $this->assertSame(1, $page->total());
        $this->assertCount(1, $page->items()[0]->items);
        $this->assertSame((int) $vendorA->id, (int) $page->items()[0]->items->first()->vendor_id);
    }

    // ─── V2: the detail read ────────────────────────────────────────────────

    public function test_find_for_vendor_is_reachable_through_the_service(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->issueSingleVendorInvoice($vendor, '60.00', 'idem-vsurf-007');

        $found = $this->invoices->findForVendor((int) $vendor->id, $this->tenantId, (int) $invoice->id);

        $this->assertNotNull($found);
        $this->assertSame((int) $invoice->id, (int) $found->id);
        $this->assertFalse($found->relationLoaded('payments'));
    }

    public function test_vendor_detail_excludes_an_order_linked_from_another_tenant_for_the_same_seller(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->issueSingleVendorInvoice($vendor, '60.00', 'vendor-detail-tenant');
        $ownOrder = $invoice->orders()->sole();
        $foreignTenant = Tenant::factory()->create();
        Order::factory()->forVendor($vendor->id)->create([
            'tenant_id' => $foreignTenant->id,
            'user_id' => User::factory()->create(['tenant_id' => $foreignTenant->id])->id,
            'currency_id' => $invoice->currency_id,
            'invoice_id' => $invoice->id,
        ]);

        // The explicit tenant argument must constrain eager loads even in
        // a central read where no implicit tenant scope is available.
        $found = app(TenantContextInterface::class)->central(
            fn () => $this->invoices->findForVendor($vendor->id, $this->tenantId, $invoice->id),
        );
        self::assertSame([$ownOrder->id], $found->orders->modelKeys());
    }

    public function test_find_for_vendor_returns_null_for_an_invoice_with_no_line_of_mine(): void
    {
        $mine = Vendor::factory()->create();
        $theirs = Vendor::factory()->create();

        $invoice = $this->issueSingleVendorInvoice($theirs, '60.00', 'idem-vsurf-008');

        // Indistinguishable from "does not exist" — the controller renders 404.
        $this->assertNull(
            $this->invoices->findForVendor((int) $mine->id, $this->tenantId, (int) $invoice->id),
        );
    }

    public function test_detail_resource_omits_buyer_billing_snapshot(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->issueSingleVendorInvoice($vendor, '60.00', 'idem-vsurf-009');

        $invoice->forceFill(['billing_snapshot' => array_merge($invoice->billing_snapshot ?? [], [
            'email' => 'buyer@example.com',
            'phone' => '+15551234567',
        ])])->save();

        $found = $this->invoices->findForVendor((int) $vendor->id, $this->tenantId, (int) $invoice->id);
        $payload = (new InvoiceResource($found))->toArray(request());

        $this->assertArrayNotHasKey('billing_snapshot', $payload);
        $this->assertStringNotContainsString('buyer@example.com', json_encode($payload));
        $this->assertStringNotContainsString('+15551234567', json_encode($payload));
    }

    // ─── V3: totals, line ids, order link, currency ─────────────────────────

    public function test_resource_exposes_a_stable_id_on_every_line(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->issueSingleVendorInvoice($vendor, '60.00', 'idem-vsurf-010');

        $found = $this->invoiceRepository->findForVendor((int) $vendor->id, $this->tenantId, (int) $invoice->id);
        $payload = (new BaseInvoiceResource($found))->toArray(request());

        $this->assertNotEmpty($payload['items']);

        foreach ($payload['items'] as $line) {
            $this->assertArrayHasKey('id', $line);
            $this->assertIsInt($line['id']);
        }
    }

    public function test_vendor_line_subtotal_sums_only_the_vendors_own_lines(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorA->id]);
        $productB = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorB->id]);

        $orderA = $this->createPaidOrder('60.00', null, (int) $vendorA->id);
        $orderB = $this->createPaidOrder('40.00', (int) $orderA->user_id, (int) $vendorB->id);
        $this->createOrderItems($orderA, [
            ['line_total' => '60.00', 'product_id' => (int) $productA->id, 'vendor_id' => (int) $vendorA->id],
        ]);
        $this->createOrderItems($orderB, [
            ['line_total' => '40.00', 'product_id' => (int) $productB->id, 'vendor_id' => (int) $vendorB->id],
        ]);
        $invoice = $this->invoices->issueForOrders([$orderA->fresh(), $orderB->fresh()], (int) $orderA->user_id, 'idem-vsurf-011');

        $found = $this->invoiceRepository->findForVendor((int) $vendorA->id, $this->tenantId, (int) $invoice->id);
        $payload = (new BaseInvoiceResource($found))->toArray(request());

        $this->assertSame('60.00', $payload['vendor_totals']['subtotal']);
        $this->assertSame('60.00', $payload['vendor_totals']['grand_total']);
        $this->assertCount(1, $payload['items']);
        $this->assertArrayNotHasKey('invoice_grand_total', $payload);
    }

    public function test_vendor_invoice_list_and_detail_include_only_own_shipping(): void
    {
        $orders = [];
        $buyerId = null;
        foreach ([['60.00', '7.25', '67.25'], ['40.00', '3.50', '43.50']] as [$subtotal, $shipping, $total]) {
            $vendor = Vendor::factory()->create();
            $product = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendor->id]);
            $order = $this->createPaidOrder($subtotal, $buyerId, $vendor->id);
            $buyerId = $order->user_id;
            $order->update(['shipping_total' => $shipping, 'grand_total' => $total]);
            $this->createOrderItems($order, [
                ['line_total' => $subtotal, 'product_id' => $product->id, 'vendor_id' => $vendor->id],
            ]);
            $orders[] = $order->fresh();
        }
        $invoice = $this->invoices->issueForOrders($orders, $buyerId, 'idem-vsurf-shipping');

        foreach ($orders as $order) {
            $page = $this->invoiceRepository->listForVendor($order->vendor_id, $this->tenantId);
            $detail = $this->invoices->findForVendor($order->vendor_id, $this->tenantId, $invoice->id);
            $listed = (new BaseInvoiceResource($page->items()[0]))->toArray(request());
            $shown = (new InvoiceResource($detail))->toArray(request());

            self::assertSame($order->id, $listed['order_id']);
            self::assertSame($order->shipping_total, $shown['vendor_totals']['shipping_total']);
            self::assertSame($order->grand_total, $shown['vendor_totals']['grand_total']);
            self::assertSame($shown['vendor_totals'], $listed['vendor_totals']);
        }
    }

    public function test_resource_links_the_invoice_to_the_vendors_own_order(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorA->id]);
        $productB = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorB->id]);

        $orderA = $this->createPaidOrder('60.00', null, (int) $vendorA->id);
        $this->createOrderItems($orderA, [
            ['line_total' => '60.00', 'product_id' => (int) $productA->id, 'vendor_id' => (int) $vendorA->id],
        ]);

        $orderB = $this->createPaidOrder('40.00', (int) $orderA->user_id, (int) $vendorB->id);
        $this->createOrderItems($orderB, [
            ['line_total' => '40.00', 'product_id' => (int) $productB->id, 'vendor_id' => (int) $vendorB->id],
        ]);

        $invoice = $this->invoices->issueForOrders(
            [$orderA->fresh(), $orderB->fresh()],
            (int) $orderA->user_id,
            'idem-vsurf-012',
        );

        $asA = $this->invoiceRepository->findForVendor((int) $vendorA->id, $this->tenantId, (int) $invoice->id);
        $asB = $this->invoiceRepository->findForVendor((int) $vendorB->id, $this->tenantId, (int) $invoice->id);

        $payloadA = (new BaseInvoiceResource($asA))->toArray(request());
        $payloadB = (new BaseInvoiceResource($asB))->toArray(request());

        // Each vendor gets ITS OWN child order, never the other's.
        $this->assertSame((int) $orderA->id, $payloadA['order_id']);
        $this->assertSame((int) $orderB->id, $payloadB['order_id']);

        $search = fn (string $term): int => $this->invoiceRepository
            ->listForVendor($vendorA->id, $this->tenantId, ['search' => $term])->total();
        self::assertSame(1, $search($orderA->order_number));
        self::assertSame(0, $search($orderB->order_number));
    }

    public function test_resource_embeds_the_currency_and_the_date_columns(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->issueSingleVendorInvoice($vendor, '60.00', 'idem-vsurf-013');
        $this->markInvoicePaid($invoice);

        $found = $this->invoiceRepository->findForVendor((int) $vendor->id, $this->tenantId, (int) $invoice->id);
        $payload = (new BaseInvoiceResource($found))->toArray(request());

        $this->assertArrayHasKey('currency_id', $payload);
        $this->assertArrayHasKey('currency', $payload);
        $this->assertArrayHasKey('due_at', $payload);
        $this->assertArrayHasKey('paid_at', $payload);
        $this->assertNotNull($payload['paid_at']);

        if ($payload['currency'] !== null) {
            $this->assertArrayHasKey('code', $payload['currency']);
            $this->assertArrayHasKey('symbol', $payload['currency']);
        }
    }

    public function test_pre_existing_keys_are_untouched(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->issueSingleVendorInvoice($vendor, '60.00', 'idem-vsurf-014');

        $found = $this->invoiceRepository->findForVendor((int) $vendor->id, $this->tenantId, (int) $invoice->id);
        $payload = (new BaseInvoiceResource($found))->toArray(request());

        foreach (['id', 'invoice_number', 'status', 'status_label', 'issued_at', 'buyer', 'items'] as $key) {
            $this->assertArrayHasKey($key, $payload);
        }

        foreach (['sku', 'name', 'quantity', 'unit_price', 'line_total'] as $key) {
            $this->assertArrayHasKey($key, $payload['items'][0]);
        }
    }

    private function issueSingleVendorInvoice(Vendor $vendor, string $total, string $idempotencyKey): Invoice
    {
        $product = Product::factory()->create(['tenant_id' => $this->tenantId, 'vendor_id' => $vendor->id]);

        $order = $this->createPaidOrder($total, null, (int) $vendor->id);
        $this->createOrderItems($order, [
            ['line_total' => $total, 'product_id' => (int) $product->id, 'vendor_id' => (int) $vendor->id],
        ]);

        return $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, $idempotencyKey);
    }
}
