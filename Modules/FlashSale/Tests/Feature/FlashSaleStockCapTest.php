<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\DTOs\FlashSalePrice;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Exceptions\FlashSaleCapacityUnavailable;
use Modules\FlashSale\App\Listeners\IncrementFlashSaleSoldCount;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleAllocation;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Models\FlashSaleTranslation;
use Modules\FlashSale\App\Services\FlashSalePriceResolver;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Models\Order;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-040-001 / REQ-040-002 — Stock cap enforcement and checkout-time
 * re-verification via the atomic incrementSoldCount() and price resolver.
 *
 * SQLite in-memory with sync queue: assert the mechanism, not threads.
 */
class FlashSaleStockCapTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private FlashSaleProductServiceInterface $productService;

    private FlashSalePriceResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'FSCAP_T',
            'email' => 'fscap@example.test',
            'phone' => '+8000000101',
            'is_active' => 1,
        ]);

        $this->productService = app(FlashSaleProductServiceInterface::class);
        $this->resolver = app(FlashSalePriceResolver::class);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function createFlashSale(
        int $tenantId,
        int $status = FlashSaleStatus::ACTIVE->value,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): FlashSale {
        $sale = FlashSale::create([
            'tenant_id' => $tenantId,
            'status' => $status,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'published_at' => $startsAt,
        ]);

        FlashSaleTranslation::create([
            'flash_sale_id' => $sale->id,
            'locale' => 'en',
            'name' => 'Test Flash Sale',
            'slug' => 'test-flash-sale-'.$sale->id,
            'description' => 'Test description',
        ]);

        return $sale;
    }

    private function createProductVariant(int $tenantId, int $variantId): void
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now()->subDay(),
        ]);
        DB::table('product_variants')->insert([
            'id' => $variantId,
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'sku' => "VARIANT-{$variantId}",
            'price' => 100.00,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function enrollVariant(
        FlashSale $flashSale,
        int $variantId,
        float $salePrice,
        ?int $stockLimit = null,
    ): FlashSaleProduct {
        return FlashSaleProduct::create([
            'flash_sale_id' => $flashSale->id,
            'tenant_id' => $flashSale->tenant_id,
            'variant_id' => $variantId,
            'sale_price' => $salePrice,
            'stock_limit' => $stockLimit,
            'sold_count' => 0,
            'is_active' => 1,
        ]);
    }

    // ─── REQ-040-001: Atomic increment with stock cap ───────────────────

    public function test_order_confirmation_counts_only_attributed_units_once(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $enrolled = $this->enrollVariant($sale, 700, 42.50);
        $order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => null,
            'currency_id' => Currency::factory()->create()->id,
        ]);
        $fields = ['tenant_id' => $this->tenant->id, 'variant_id' => 700, 'product_name' => 'Example', 'quantity' => 2, 'unit_price' => '42.50'];
        $order->items()->create($fields);
        $order->items()->create($fields + ['flash_sale_product_id' => $enrolled->id]);
        $event = new OrderConfirmed($order);
        $listener = app(IncrementFlashSaleSoldCount::class);
        $listener->handle($event);
        $listener->handle($event);
        $this->assertSame(2, (int) $enrolled->fresh()->sold_count);
        $this->assertSame(1, $order->items()->whereNotNull('flash_sale_counted_at')->count());
    }

    public function test_increment_succeeds_when_under_stock_limit(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $product = $this->enrollVariant($sale, 100, 50.00, stockLimit: 2);

        $result = $this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, 1);

        $this->assertTrue($result);
        $this->assertEquals(1, $product->fresh()->sold_count);
    }

    public function test_increment_fails_when_stock_limit_reached(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $product = $this->enrollVariant($sale, 101, 50.00, stockLimit: 1);

        // First increment succeeds.
        $this->assertTrue($this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, 1));
        $this->assertEquals(1, $product->fresh()->sold_count);

        // Second increment fails — cap reached.
        $this->assertFalse($this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, 1));
        $this->assertEquals(1, $product->fresh()->sold_count); // unchanged
    }

    public function test_increment_cannot_update_another_enrollment_even_when_target_is_ineligible(): void
    {
        $otherTenant = Tenant::create([
            'code' => 'FSCAP_OTHER',
            'email' => 'fscap-other@example.test',
            'phone' => '+8000000102',
            'is_active' => 1,
        ]);
        $sale = $this->createFlashSale($this->tenant->id);
        $target = $this->enrollVariant($sale, 180, 50.00, stockLimit: 1);
        $sibling = $this->enrollVariant($sale, 181, 50.00, stockLimit: 4);
        $other = $this->enrollVariant($this->createFlashSale($otherTenant->id), 182, 50.00, stockLimit: 4);

        $this->assertTrue($this->productService->incrementSoldCount($this->tenant->id, $target->id, 1));
        $this->assertFalse($this->productService->incrementSoldCount($this->tenant->id, $target->id, 1));
        $this->assertFalse($this->productService->incrementSoldCount($this->tenant->id, $other->id, 1));

        $sibling->update(['is_active' => 0]);
        $this->assertFalse($this->productService->incrementSoldCount($this->tenant->id, $sibling->id, 1));
        $this->assertSame(1, (int) $target->fresh()->sold_count);
        $this->assertSame(0, (int) $sibling->fresh()->sold_count);
        $this->assertSame(0, (int) $other->fresh()->sold_count);
    }

    public function test_reconciliation_requires_review_and_does_not_double_count_legacy_lines(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $offer = $this->enrollVariant($sale, 183, 50.00, stockLimit: 8);
        $offer->update(['sold_count' => 6]);
        $order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => null,
            'currency_id' => Currency::factory()->create()->id,
        ]);
        $item = $order->items()->create(['tenant_id' => $this->tenant->id, 'variant_id' => 183, 'product_name' => 'Example',
            'quantity' => 2, 'unit_price' => '50.00', 'flash_sale_product_id' => $offer->id]);
        $order->statusHistory()->create(['tenant_id' => $this->tenant->id, 'to_status' => 'confirmed', 'created_at' => now()]);
        $options = ['tenant' => (string) $this->tenant->id, '--enrollment' => (string) $offer->id];

        $this->artisan('flash-sales:reconcile', $options)->assertSuccessful();
        $this->assertSame(6, (int) $offer->fresh()->sold_count);
        $this->assertNull($item->fresh()->flash_sale_counted_at);
        $this->artisan('flash-sales:reconcile', $options + ['--apply' => true, '--expect' => '5'])->assertFailed();
        $this->artisan('flash-sales:reconcile', $options + ['--apply' => true, '--expect' => '6'])->assertSuccessful();
        $this->assertSame(2, (int) $offer->fresh()->sold_count);
        $this->assertNotNull($item->fresh()->flash_sale_counted_at);

        app(IncrementFlashSaleSoldCount::class)->handle(new OrderConfirmed($order));
        $this->assertSame(2, (int) $offer->fresh()->sold_count);
    }

    public function test_increment_allows_unlimited_when_stock_limit_null(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $product = $this->enrollVariant($sale, 102, 50.00, stockLimit: null);

        $this->assertTrue($this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, 5));
        $this->assertEquals(5, $product->fresh()->sold_count);

        $this->assertTrue($this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, 10));
        $this->assertEquals(15, $product->fresh()->sold_count);
    }

    public function test_increment_rejects_zero_quantity(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $product = $this->enrollVariant($sale, 103, 50.00, stockLimit: null);

        $this->assertFalse($this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, 0));
        $this->assertEquals(0, $product->fresh()->sold_count);
    }

    public function test_increment_rejects_negative_quantity(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $product = $this->enrollVariant($sale, 104, 50.00, stockLimit: null);

        $this->assertFalse($this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, -1));
        $this->assertEquals(0, $product->fresh()->sold_count);
    }

    // ─── REQ-040-002: Resolver returns null after cap / expiry ──────────

    public function test_resolver_returns_null_when_stock_limit_reached(): void
    {
        $now = now();
        $sale = $this->createFlashSale(
            $this->tenant->id,
            FlashSaleStatus::ACTIVE->value,
            $now->copy()->subHour()->toDateTimeString(),
            $now->copy()->addHour()->toDateTimeString(),
        );
        $product = $this->enrollVariant($sale, 200, 50.00, stockLimit: 1);
        $this->createProductVariant($this->tenant->id, 200);

        // Cap it.
        $this->productService->incrementSoldCount((int) $this->tenant->id, (int) $product->id, 1);

        // Resolver should now return null — cap reached.
        $resolved = $this->resolver->resolve(200, $this->tenant->id, $now);
        $this->assertNull($resolved);
    }

    public function test_resolver_returns_null_after_sale_ends(): void
    {
        $now = now();
        $sale = $this->createFlashSale(
            $this->tenant->id,
            FlashSaleStatus::ACTIVE->value,
            $now->copy()->subDays(2)->toDateTimeString(),
            $now->copy()->subDay()->toDateTimeString(), // ended yesterday
        );
        $this->enrollVariant($sale, 201, 50.00, stockLimit: null);
        $this->createProductVariant($this->tenant->id, 201);

        // Even though status is ACTIVE and stock is fine, ends_at is past.
        $resolved = $this->resolver->resolve(201, $this->tenant->id, $now);
        $this->assertNull($resolved);
    }

    public function test_resolver_returns_price_for_in_window_active_sale(): void
    {
        $now = now();
        $sale = $this->createFlashSale(
            $this->tenant->id,
            FlashSaleStatus::ACTIVE->value,
            $now->copy()->subHour()->toDateTimeString(),
            $now->copy()->addHour()->toDateTimeString(),
        );
        $product = $this->enrollVariant($sale, 202, 50.00, stockLimit: null);
        $this->createProductVariant($this->tenant->id, 202);

        $resolved = $this->resolver->resolve(202, $this->tenant->id, $now);

        $this->assertNotNull($resolved);
        $this->assertInstanceOf(FlashSalePrice::class, $resolved);
        $this->assertEquals(50.00, $resolved->salePrice);
        $this->assertEquals($sale->id, $resolved->flashSaleId);
        $this->assertEquals($product->id, $resolved->flashSaleProductId);
    }

    public function test_resolver_returns_null_for_cancelled_sale(): void
    {
        $now = now();
        $sale = $this->createFlashSale(
            $this->tenant->id,
            FlashSaleStatus::CANCELLED->value,
            $now->copy()->subHour()->toDateTimeString(),
            $now->copy()->addHour()->toDateTimeString(),
        );
        $this->enrollVariant($sale, 203, 50.00, stockLimit: null);
        $this->createProductVariant($this->tenant->id, 203);

        $resolved = $this->resolver->resolve(203, $this->tenant->id, $now);
        $this->assertNull($resolved);
    }

    public function test_resolver_returns_null_for_ended_sale(): void
    {
        $now = now();
        $sale = $this->createFlashSale(
            $this->tenant->id,
            FlashSaleStatus::ENDED->value,
            $now->copy()->subDays(2)->toDateTimeString(),
            $now->copy()->subDay()->toDateTimeString(),
        );
        $this->enrollVariant($sale, 204, 50.00, stockLimit: null);
        $this->createProductVariant($this->tenant->id, 204);

        $resolved = $this->resolver->resolve(204, $this->tenant->id, $now);
        $this->assertNull($resolved);
    }

    public function test_capture_rolls_back_when_the_hold_or_its_original_order_line_cannot_be_updated(): void
    {
        $sale = $this->createFlashSale($this->tenant->id);
        $offer = $this->enrollVariant($sale, 701, 42.5);
        $currency = Currency::factory()->create();
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'currency_id' => $currency->id]);
        $item = $order->items()->create(['tenant_id' => $this->tenant->id, 'variant_id' => 701, 'product_name' => 'Example',
            'quantity' => 2, 'unit_price' => '42.50', 'flash_sale_product_id' => $offer->id]);
        $hold = FlashSaleAllocation::create(['tenant_id' => $this->tenant->id, 'flash_sale_product_id' => $offer->id,
            'order_id' => $order->id, 'order_item_id' => $item->id, 'currency_id' => $currency->id,
            'user_id' => $order->user_id, 'quantity' => 2, 'discount_amount' => '15.00', 'status' => FlashSaleAllocationStatus::HELD]);
        $service = app(FlashSaleAllocationInterface::class);
        try {
            $service->reserve($this->tenant->id, $order->id, $item->id, $offer->id, 702, (int) $order->user_id,
                2, $currency->id, '42.50', '15.00', now());
            self::fail('A different variant cannot replay an existing hold.');
        } catch (FlashSaleCapacityUnavailable) {
            self::assertSame(FlashSaleAllocationStatus::HELD, $hold->refresh()->status);
        }

        foreach (['wrong_line', 'veto'] as $failure) {
            DB::table('order_items')->where('id', $item->id)->update(['flash_sale_product_id' => $failure === 'wrong_line' ? null : $offer->id]);
            if ($failure === 'veto') {
                FlashSaleAllocation::updating(static fn () => false);
            }
            try {
                $service->captureForOrder($this->tenant->id, $order->id);
                self::fail('Capture must fail on '.$failure);
            } catch (\DomainException) {
                self::assertSame(0, (int) $offer->refresh()->sold_count);
                self::assertSame(FlashSaleAllocationStatus::HELD, $hold->refresh()->status);
                self::assertNull($item->refresh()->flash_sale_counted_at);
            }
        }
    }
}
