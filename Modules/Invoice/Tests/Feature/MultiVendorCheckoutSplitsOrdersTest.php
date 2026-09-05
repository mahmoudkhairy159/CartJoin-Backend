<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Models\Order;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, US1 (REQ-079-001..005): one checkout of a cart
 * spanning N vendors produces N `Order` rows under exactly one umbrella
 * `Invoice`, with each order's totals summing to the invoice total to the
 * cent.
 *
 * Drives the real `CheckoutService` rather than `InvoiceService::
 * issueForOrders()` directly — the vendor *grouping* is the behaviour under
 * test here, and it only happens inside checkout.
 */
class MultiVendorCheckoutSplitsOrdersTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCheckoutFixtures();
        $this->bindInventoryDouble();
    }

    /**
     * REQ-079-001 acceptance, verbatim: "A cart with items from 2 vendors and
     * 1 tenant-owned product produces exactly 3 Order rows after checkout."
     */
    public function test_two_vendors_plus_a_tenant_owned_product_produce_three_orders_under_one_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);
        $variantTenantOwned = $this->createActiveVariant(null);

        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 2, '20.00');
        $this->addCartItem($cart, $variantTenantOwned, 1, '30.00');

        $invoice = $this->checkoutInvoice('idem-079-three-groups');

        // Exactly 3 orders, exactly 1 invoice — for this checkout and in the
        // database as a whole.
        $this->assertCount(3, $invoice->orders);
        $this->assertSame(3, Order::where('tenant_id', $this->tenantId)->count());
        $this->assertSame(1, Invoice::where('tenant_id', $this->tenantId)->count());

        // REQ-079-004: the invoice exists before any payment has been
        // captured, in an "awaiting payment" state — not the old
        // post-payment `paid` issuance.
        $this->assertSame(InvoiceStatus::ISSUED, $invoice->status);
        $this->assertNotNull($invoice->issued_at);

        // Every order is linked to the umbrella invoice and shares its tenant.
        foreach ($invoice->orders as $order) {
            $this->assertSame((int) $invoice->id, (int) $order->invoice_id);
            $this->assertSame($this->tenantId, (int) $order->tenant_id);
        }
        $this->assertSame($this->tenantId, (int) $invoice->tenant_id);

        // Each order's items belong to exactly one vendor (REQ-079-001), and
        // the three groups are precisely vendor A, vendor B, and the
        // tenant-owned (null-vendor) group.
        $groupKeys = [];
        foreach ($invoice->orders as $order) {
            $vendorIds = $order->items->pluck('vendor_id')->unique()->values();

            $this->assertCount(
                1,
                $vendorIds,
                "Order {$order->order_number} must contain exactly one vendor's lines.",
            );

            $vendorId = $vendorIds->first();

            // orders.vendor_id is the order-level owner and must agree with
            // the group's line snapshots (NULL for the tenant-owned group).
            $this->assertSame(
                $vendorId === null ? null : (int) $vendorId,
                $order->vendor_id === null ? null : (int) $order->vendor_id,
                "Order {$order->order_number} orders.vendor_id must match its vendor group.",
            );

            $groupKeys[] = $vendorId === null ? 'tenant' : (int) $vendorId;
        }

        sort($groupKeys);
        $expected = [(int) $vendorA->id, (int) $vendorB->id, 'tenant'];
        sort($expected);
        $this->assertSame($expected, $groupKeys);

        // Invoice lines inherit the order-level owner: every invoice_items
        // row for a vendor order carries that vendor's id, and the
        // tenant-owned group's lines carry NULL.
        $invoice->load('items');
        foreach ($invoice->orders as $order) {
            $orderItemIds = $order->items->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $invoiceLines = $invoice->items->whereIn('order_item_id', $orderItemIds);

            $this->assertCount(count($orderItemIds), $invoiceLines);
            $this->assertSame(
                [$order->vendor_id === null ? null : (int) $order->vendor_id],
                $invoiceLines->pluck('vendor_id')->map(fn ($id) => $id === null ? null : (int) $id)->unique()->values()->all(),
                "invoice_items.vendor_id must match orders.vendor_id for order {$order->order_number}.",
            );
        }

        // REQ-079-005: SUM(child orders.grand_total) === invoice.grand_total,
        // to the cent, compared as decimal strings (never floats).
        $this->assertSame(
            $this->sumGrandTotals($invoice->orders),
            (string) $invoice->grand_total,
        );

        // The same invariant for every other money column the invoice
        // aggregates — Invoice must never compute a total independently.
        foreach (['subtotal', 'discount_total', 'tax_total', 'shipping_total'] as $column) {
            $sum = '0.00';
            foreach ($invoice->orders as $order) {
                $sum = bcadd($sum, (string) $order->{$column}, 2);
            }

            $this->assertSame($sum, (string) $invoice->{$column}, "invoice.{$column} must equal the sum of its orders'.");
        }
    }

    /**
     * Every line of the cart survives the split exactly once — grouping must
     * partition the cart, never drop or duplicate a line.
     */
    public function test_the_split_partitions_the_cart_without_losing_or_duplicating_lines(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);

        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 3, '5.00');

        $invoice = $this->checkoutInvoice('idem-079-partition');

        $orderedVariantIds = $invoice->orders
            ->flatMap(fn (Order $order) => $order->items->pluck('variant_id'))
            ->map(fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            [(int) $variantA->id, (int) $variantB->id],
            $orderedVariantIds,
        );

        // Quantities are carried over untouched, per vendor group.
        $vendorAOrder = $invoice->orders->first(
            fn (Order $order) => (int) $order->vendor_id === (int) $vendorA->id,
        );
        $vendorBOrder = $invoice->orders->first(
            fn (Order $order) => (int) $order->vendor_id === (int) $vendorB->id,
        );

        $this->assertSame(1, (int) $vendorAOrder->items->first()->quantity);
        $this->assertSame(3, (int) $vendorBOrder->items->first()->quantity);
    }

    /**
     * The N=1 regression case (spec Edge Cases): a single-vendor cart is the
     * same code path, not a special case — one order, one invoice, and a
     * response shape identical to the N>1 case, so no API consumer needs to
     * branch on the number of vendors.
     */
    public function test_single_vendor_cart_still_produces_exactly_one_order_and_one_invoice(): void
    {
        $vendor = Vendor::factory()->create();
        $variant = $this->createActiveVariant((int) $vendor->id);

        $cart = $this->createCart();
        $this->addCartItem($cart, $variant, 2, '15.00');

        $invoice = $this->checkoutInvoice('idem-079-single-vendor');

        $this->assertCount(1, $invoice->orders);
        $this->assertSame(1, Order::where('tenant_id', $this->tenantId)->count());
        $this->assertSame(1, Invoice::where('tenant_id', $this->tenantId)->count());

        $order = $invoice->orders->first();
        $this->assertSame((int) $invoice->id, (int) $order->invoice_id);
        $this->assertSame((int) $vendor->id, (int) $order->vendor_id);

        // Same invariant as the multi-vendor case, and the same `orders`
        // collection shape — just one entry.
        $this->assertSame(
            $this->sumGrandTotals($invoice->orders),
            (string) $invoice->grand_total,
        );
        $this->assertSame((string) $order->grand_total, (string) $invoice->grand_total);
    }

    /**
     * A cart made up only of tenant-owned (no-vendor) products still forms a
     * single group and gets its own invoice (spec Edge Cases).
     */
    public function test_cart_of_only_tenant_owned_products_produces_one_order_and_one_invoice(): void
    {
        $first = $this->createActiveVariant(null);
        $second = $this->createActiveVariant(null);

        $cart = $this->createCart();
        $this->addCartItem($cart, $first, 1, '12.00');
        $this->addCartItem($cart, $second, 1, '8.00');

        $invoice = $this->checkoutInvoice('idem-079-tenant-only');

        $this->assertCount(1, $invoice->orders);

        $order = $invoice->orders->first();
        $this->assertNull($order->vendor_id, 'The tenant-owned group must produce an order with vendor_id NULL.');
        $this->assertCount(2, $order->items);
        $this->assertSame([null], $order->items->pluck('vendor_id')->unique()->values()->all());
        $this->assertSame(
            $this->sumGrandTotals($invoice->orders),
            (string) $invoice->grand_total,
        );
    }
}
