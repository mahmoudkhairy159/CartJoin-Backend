<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\CheckoutServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, REQ-079-002: every `Order` produced by one
 * checkout is created atomically with its parent `Invoice` — "a simulated
 * failure partway through multi-order creation leaves zero orders and zero
 * invoices for that checkout attempt".
 *
 * The failure is deliberately targeted at the **second** vendor group. By
 * that point the first group's order, its items and its address snapshots
 * already exist inside the still-open transaction, so this proves the whole
 * checkout rolls back — not merely that creation never started.
 */
class CheckoutAtomicityTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCheckoutFixtures();
    }

    public function test_reservation_failure_on_the_second_vendor_group_rolls_back_every_order_and_the_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);

        // Insertion order fixes the grouping order: A is reserved first, B
        // second, so the failure lands after A's order already exists.
        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 1, '20.00');

        $this->bindInventoryDouble(failOnVariantId: (int) $variantB->id);

        $this->expectException(InsufficientStockException::class);

        try {
            $this->app->make(CheckoutServiceInterface::class)->checkout(
                $this->userId,
                $this->tenantId,
                'idem-079-atomicity',
                $this->validCheckoutData(),
            );
        } finally {
            // Nothing from either vendor group survives.
            $this->assertSame(0, Order::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, OrderItem::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, OrderAddress::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, Invoice::where('tenant_id', $this->tenantId)->count());

            // Specifically: the FIRST group's order — created before the
            // failure — must be gone too.
            $this->assertSame(
                0,
                OrderItem::where('tenant_id', $this->tenantId)
                    ->where('vendor_id', $vendorA->id)
                    ->count(),
                "The first vendor group's order must be rolled back along with the failed one.",
            );
        }
    }

    /**
     * The same guarantee when the very first group fails — no invoice is
     * ever left behind without its orders.
     */
    public function test_reservation_failure_on_the_first_vendor_group_leaves_nothing_behind(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);

        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 1, '20.00');

        $this->bindInventoryDouble(failOnVariantId: (int) $variantA->id);

        $this->expectException(InsufficientStockException::class);

        try {
            $this->app->make(CheckoutServiceInterface::class)->checkout(
                $this->userId,
                $this->tenantId,
                'idem-079-atomicity-first',
                $this->validCheckoutData(),
            );
        } finally {
            $this->assertSame(0, Order::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, Invoice::where('tenant_id', $this->tenantId)->count());
        }
    }

    /**
     * A rolled-back attempt must not burn its idempotency key: the buyer can
     * retry the same checkout once stock is available and get a real
     * invoice, rather than a replay of a checkout that never happened.
     */
    public function test_a_rolled_back_attempt_can_be_retried_with_the_same_idempotency_key(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);

        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 1, '20.00');

        $this->bindInventoryDouble(failOnVariantId: (int) $variantB->id);

        try {
            // Resolved *after* binding the double — CheckoutService takes
            // InventoryServiceInterface through its constructor, so each
            // attempt needs its own instance.
            $this->app->make(CheckoutServiceInterface::class)
                ->checkout($this->userId, $this->tenantId, 'idem-079-retry', $this->validCheckoutData());
            $this->fail('Expected the first attempt to fail on the second vendor group.');
        } catch (InsufficientStockException) {
            // expected
        }

        $this->assertSame(0, Invoice::where('tenant_id', $this->tenantId)->count());

        // Stock is back — the retry succeeds and produces the full split.
        $this->bindInventoryDouble();

        $invoice = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-079-retry', $this->validCheckoutData());

        $this->assertCount(2, $invoice->orders);
        $this->assertSame(1, Invoice::where('tenant_id', $this->tenantId)->count());
        $this->assertSame(
            $this->sumGrandTotals($invoice->orders),
            (string) $invoice->grand_total,
        );
    }
}
