<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\Exceptions\CheckoutPaymentException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementServiceInterface;
use Modules\Storefront\App\Enums\ShoppingFunnelStage;
use Modules\Vendor\App\Models\Vendor;
use RuntimeException;
use Tests\TestCase;

/** Drive the real optional measurement producers through actual split checkout. */
final class ShoppingFunnelCheckoutEvidenceTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCheckoutFixtures();
        $this->bindInventoryDouble();
        $this->actingAs($this->user, 'user-api');
        config(['cart.recovery_enabled' => false]);
    }

    public function test_real_positive_adds_and_split_checkout_retain_one_placement_on_replay(): void
    {
        [$cart] = $this->measuredSplitCart();

        $placed = $this->runCheckout('measured-split');
        $replay = $this->runCheckout('measured-split');

        $this->assertTrue($placed->created);
        $this->assertFalse($replay->created);
        $this->assertSame($placed->invoice->id, $replay->invoice->id);
        $this->assertSame(0, $cart->items()->count());
        $this->assertSame(6, DB::table('shopping_funnel_events')->count());
        $receipt = DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::PURCHASE_PLACED->value)->sole();
        $this->assertSame((int) $placed->invoice->id, (int) $receipt->invoice_id);
        $this->assertNotNull($receipt->submission_receipt_id);
        $children = json_decode($receipt->child_orders, true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(2, $children);
        $this->assertEqualsCanonicalizing($placed->invoice->orders->modelKeys(), array_column($children, 'order_id'));
    }

    public function test_failed_placement_retains_attempt_but_no_order_fact_and_retry_deduplicates(): void
    {
        [$cart, $secondVariant] = $this->measuredSplitCart();
        $this->bindInventoryDouble(failOnVariantId: (int) $secondVariant->id);
        try {
            $this->runCheckout('measured-retry');
            $this->fail('The inventory fault must abort purchase placement.');
        } catch (InsufficientStockException) {
            $this->assertSame(0, Invoice::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::PURCHASE_PLACED->value)->count());
            $this->assertSame(1, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::CHECKOUT_SUBMITTED->value)->count());
            $this->assertSame(2, $cart->items()->count());
        }
        $this->bindInventoryDouble();
        $this->assertTrue($this->runCheckout('measured-retry')->created);
        $this->assertSame(1, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::CHECKOUT_SUBMITTED->value)->count());
        $this->assertSame(1, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::PURCHASE_PLACED->value)->count());
    }

    public function test_gateway_failure_after_commit_cannot_erase_or_multiply_the_placed_stage(): void
    {
        $this->measuredSplitCart();
        $this->mock(PaymentInitiatorInterface::class)->shouldReceive('initiate')->once()
            ->andThrow(new RuntimeException('Simulated gateway initialization failure.'));

        try {
            $this->runCheckout('measured-gateway-fault');
            $this->fail('The caller must see the payment initialization failure.');
        } catch (CheckoutPaymentException $error) {
            $this->assertNotNull($error->invoice->id);
            $this->assertSame(1, Invoice::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(1, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::PURCHASE_PLACED->value)->count());
        }
        $this->assertFalse($this->runCheckout('measured-gateway-fault')->created);
        $this->assertSame(1, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::PURCHASE_PLACED->value)->count());
    }

    public function test_read_recalculation_noop_and_decrease_do_not_invent_additions(): void
    {
        [$cart, $variant] = $this->measuredSplitCart();
        $carts = app(CartServiceInterface::class);
        $carts->list($cart);
        $carts->recalculate($cart);
        $item = $cart->items()->where('variant_id', $variant->id)->firstOrFail();
        $carts->updateItem($item, 2);
        $carts->updateItem($item, 2);
        $carts->updateItem($item, 1);
        $carts->updateItem($item, 0);

        $this->assertSame(3, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::ITEM_ADDED->value)->count());
        $this->assertSame(0, $cart->items()->where('variant_id', $variant->id)->count());
        $increase = DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::ITEM_ADDED->value)->orderByDesc('id')->first();
        $this->assertSame(1, (int) $increase->before_quantity);
        $this->assertSame(2, (int) $increase->after_quantity);
    }

    /** @return array{Cart, ProductVariant} */
    private function measuredSplitCart(): array
    {
        $measurement = app(ShoppingMeasurementServiceInterface::class);
        $policy = $measurement->updatePolicy($this->tenantId, true, 1);
        $admission = $measurement->admit($this->tenantId, $policy['notice_version'], request());
        request()->headers->set('X-Shopping-Journey', $admission['token']);
        $context = app(ShoppingMeasurementRequestContextInterface::class)->forRequest(request());
        $this->assertNotNull($context);
        $cart = $this->createCart();
        $second = null;
        foreach (['10.00', '20.00'] as $price) {
            $vendor = Vendor::factory()->create();
            $variant = $this->createActiveVariant((int) $vendor->id);
            $variant->update(['price' => $price]);
            $variant->product->update(['published_at' => now()->subMinute()]);
            $observed = app(ShoppingFunnelRecorderInterface::class)
                ->productViewed($context, (int) $variant->product_id, (string) Str::uuid());
            $this->assertTrue($observed['recorded']);
            app(CartServiceInterface::class)->addItem($cart, (int) $variant->id, 1);
            $second = $variant;
        }
        $this->assertSame(2, DB::table('shopping_funnel_events')->where('kind', ShoppingFunnelStage::ITEM_ADDED->value)->count());

        return [$cart, $second];
    }
}
