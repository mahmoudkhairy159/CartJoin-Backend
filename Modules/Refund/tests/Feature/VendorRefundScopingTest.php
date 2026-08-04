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

        $order = $this->createOrder('40.00');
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
    }
}
