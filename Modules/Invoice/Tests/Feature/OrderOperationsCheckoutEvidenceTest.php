<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class OrderOperationsCheckoutEvidenceTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCheckoutFixtures();
        $this->bindInventoryDouble();
    }

    public function test_actual_mixed_checkout_retains_original_owners_and_invoice_capture_provenance(): void
    {
        $vendor = Vendor::factory()->create();
        $vendorVariant = $this->createActiveVariant((int) $vendor->id);
        $storeVariant = $this->createActiveVariant(null);
        $cart = $this->createCart();
        $this->addCartItem($cart, $vendorVariant, 1, '10.00');
        $this->addCartItem($cart, $storeVariant, 1, '30.00');
        $invoice = $this->checkoutInvoice('ops-actual-mixed-checkout');
        $ids = $invoice->orders->pluck('id')->map(fn ($id) => (int) $id)->all();
        $source = app(OrderOperationsReadInterface::class);
        $before = $source->forOrders($this->tenantId, $ids, CarbonImmutable::now('UTC')->addSecond());
        $this->assertCount(2, $before);
        $this->assertSame(1, count(array_filter($before, fn ($row) => $row['vendor_id'] === null)));
        $this->assertSame(1, count(array_filter($before, fn ($row) => $row['vendor_id'] === (int) $vendor->id)));
        foreach ($before as $row) {
            $this->assertFalse($row['is_test']);
        }
        Payment::factory()->create(['tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id, 'order_id' => null,
            'currency_id' => $invoice->currency_id, 'amount' => '40.00', 'status' => PaymentStatus::PAID,
            'paid_at' => now(), 'metadata' => ['is_test' => true]]);
        foreach ($source->forOrders($this->tenantId, $ids, CarbonImmutable::now('UTC')->addSecond()) as $row) {
            $this->assertTrue($row['is_test']);
        }
        $this->assertDatabaseCount('order_operations_invoice_bindings', 2);
    }

    public function test_failed_actual_checkout_leaves_no_placement_or_parent_binding_receipts(): void
    {
        $first = $this->createActiveVariant((int) Vendor::factory()->create()->id);
        $second = $this->createActiveVariant((int) Vendor::factory()->create()->id);
        $cart = $this->createCart();
        $this->addCartItem($cart, $first, 1, '10.00');
        $this->addCartItem($cart, $second, 1, '20.00');
        $this->bindInventoryDouble(failOnVariantId: (int) $second->id);
        $this->expectException(InsufficientStockException::class);
        try {
            $this->runCheckout('ops-actual-checkout-rollback');
        } finally {
            $this->assertDatabaseCount('order_operations_placements', 0);
            $this->assertDatabaseCount('order_operations_lifecycle', 0);
            $this->assertDatabaseCount('order_operations_invoice_bindings', 0);
        }
    }
}
