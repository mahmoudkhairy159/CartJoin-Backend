<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Product\App\Models\Product;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

class VendorRefundScopingTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundServiceInterface $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
        $this->refunds = app(RefundServiceInterface::class);
    }

    public function test_vendor_search_matches_order_numbers_but_never_internal_refund_details(): void
    {
        $vendor = Vendor::factory()->create();
        $order = $this->createOrder('40.00', null, $vendor->id);
        $items = $this->createOrderItems($order, [
            ['line_total' => '40.00', 'vendor_id' => $vendor->id],
        ]);
        $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::COD);
        $refund = $this->refunds->initiate($order, $this->linePayload($items), '40.00', $this->makeTenantAdmin())[0];
        $refund->forceFill([
            'reason' => 'private-customer-message',
            'failure_reason' => 'private-service-message',
            'provider_refund_id' => 'private-provider-reference',
        ])->saveQuietly();

        $count = fn (array $filters): int => $this->refunds->listForVendor($vendor->id, $this->tenantId, $filters)->total();
        $this->assertSame(1, $count(['search' => $order->order_number, 'orderId' => $order->id]));
        foreach (['private-customer-message', 'private-service-message', 'private-provider-reference'] as $value) {
            $this->assertSame(0, $count(['search' => $value]));
        }
        $this->assertSame(0, $count(['orderId' => $order->id + 1]));
        $buyerCount = fn (string $term): int => $this->refunds->listForUser(
            $order->user_id, $this->tenantId, ['search' => $term],
        )->total();
        $this->assertSame(1, $buyerCount($order->order_number));
        $this->assertSame(1, $buyerCount('private-customer-message'));
        $this->assertSame(0, $buyerCount('private-service-message'));
        $this->assertSame(0, $buyerCount('private-provider-reference'));
        $this->assertSame(0, $count(['dateRange' => ['2001-01-01', '2001-01-02']]));
        $date = $refund->created_at->toDateString();
        $this->assertSame(1, $count(['dateRange' => [$date, $date]]));
    }

    public function test_vendor_can_only_see_own_refunds_cross_vendor_is_404(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->create([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $vendorA->id,
        ]);
        $productB = Product::factory()->create([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $vendorB->id,
        ]);

        $order = $this->createOrder('40.00', null, (int) $vendorA->id);
        $items = $this->createOrderItems($order, [
            ['line_total' => '40.00', 'product_id' => (int) $productA->id],
        ]);
        $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::COD);

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '40.00',
            $this->makeTenantAdmin(),
        )[0];

        $this->assertNotNull(
            $this->refunds->findForVendor((int) $vendorA->id, $this->tenantId, (int) $refund->id)
        );
        $this->assertNull(
            $this->refunds->findForVendor((int) $vendorB->id, $this->tenantId, (int) $refund->id)
        );

        $otherTenant = Tenant::factory()->create();
        $this->assertNull(
            $this->refunds->findForVendor((int) $vendorA->id, (int) $otherTenant->id, (int) $refund->id)
        );

        // $productB exists so the fixture covers a two-vendor catalogue even
        // though this order only carries vendor A's line.
        $this->assertNotNull($productB);
    }

    /**
     * A refund header on a multi-vendor order covers both vendors' lines.
     * Passing the ownership check must reveal only the caller's own lines —
     * never a competitor's quantities and amounts.
     */
    public function test_vendor_sees_only_its_own_lines_of_a_shared_refund(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->create([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $vendorA->id,
        ]);
        $productB = Product::factory()->create([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $vendorB->id,
        ]);

        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [
            ['line_total' => '60.00', 'product_id' => (int) $productA->id],
            ['line_total' => '40.00', 'product_id' => (int) $productB->id],
        ]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '100.00',
            $this->makeTenantAdmin(),
        )[0];

        // The header itself carries both vendors' lines.
        $this->assertCount(2, $refund->fresh()->items);

        $asVendorA = $this->refunds->findForVendor((int) $vendorA->id, $this->tenantId, (int) $refund->id);

        $this->assertNotNull($asVendorA);
        $this->assertCount(1, $asVendorA->items);
        $this->assertSame(
            (int) $items[0]->id,
            (int) $asVendorA->items->first()->order_item_id,
        );

        $asVendorB = $this->refunds->findForVendor((int) $vendorB->id, $this->tenantId, (int) $refund->id);

        $this->assertNotNull($asVendorB);
        $this->assertCount(1, $asVendorB->items);
        $this->assertSame(
            (int) $items[1]->id,
            (int) $asVendorB->items->first()->order_item_id,
        );
    }

    /**
     * AUTH-001: historical vendor ownership must survive product deletion —
     * it must be read from the immutable order_items.vendor_id snapshot, not
     * re-derived from a live join to the (now-gone) Product row.
     */
    public function test_product_deletion_does_not_hide_the_vendors_historical_refund(): void
    {
        $vendorA = Vendor::factory()->create();

        $productA = Product::factory()->create([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $vendorA->id,
        ]);

        $order = $this->createOrder('40.00', null, (int) $vendorA->id);
        $items = $this->createOrderItems($order, [
            ['line_total' => '40.00', 'product_id' => (int) $productA->id, 'vendor_id' => (int) $vendorA->id],
        ]);
        $this->createPaidPayment($order, '40.00', PaymentGatewayProvider::COD);

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '40.00',
            $this->makeTenantAdmin(),
        )[0];

        $productA->delete();

        $this->assertNotNull(
            $this->refunds->findForVendor((int) $vendorA->id, $this->tenantId, (int) $refund->id)
        );
    }
}
