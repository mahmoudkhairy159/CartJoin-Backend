<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Product\App\Enums\ProductStatus;
use Tests\TestCase;

/**
 * S1 — PriceResolver pipeline ordering.
 *
 * Spec REQ-017-002: stages run in fixed order
 *   base → flash sale → promotion → coupon → tax
 * and each stage's effect is observable in the PriceQuote's source metadata
 * and money fields.
 *
 * Seeds a minimal fixture set (FK disabled in test env) covering:
 *   - a product_variants row with a base price
 *   - a product_prices tier
 *   - an active flash sale on the variant
 * Then asserts the resolver picks the flash-sale price (lower than base) and
 * records `source.flash_sale.applied = true`.
 */
class PriceResolverPipelineTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId = 500;

    private int $variantId = 500;

    protected function setUp(): void
    {
        parent::setUp();
        // RefreshDatabase rolls back the DB but not the cache store — clear
        // it so display quotes aren't polluted across tests.
        Cache::flush();

        // The resolver's stage 1 requires the tenant row to exist; seed one
        // (FK disabled in test env so no cascade concerns).
        DB::table('tenants')->insert([
            'id' => $this->tenantId,
            'code' => 'TEN-PIPE',
            'type' => 1,
            'is_active' => 1,
            'email' => 'pipe@test.local',
            'phone' => '+10000000001',
        ]);

        DB::table('products')->insert([
            'id' => 1, 'tenant_id' => $this->tenantId, 'sku' => 'PIPE-PRODUCT', 'slug' => 'pipe-product',
            'status' => ProductStatus::ACTIVE->value, 'published_at' => now()->subDay(),
        ]);
        DB::table('product_variants')->insert([
            'id' => $this->variantId,
            'product_id' => 1,
            'tenant_id' => $this->tenantId,
            'sku' => 'PIPE-TEST',
            'price' => 100.00,
            'compare_at_price' => 120.00,
            'cost_price' => 50.00,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        DB::table('product_prices')->insert([
            'variant_id' => $this->variantId,
            'tenant_id' => $this->tenantId,
            'vendor_id' => null,
            'type' => ProductPriceType::REGULAR->value,
            'price' => 90.00, // tier slightly below variant.price
            'min_quantity' => 1,
            'start_at' => null,
            'end_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_base_stage_prefers_tier_price_over_variant_price(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);
        $ctx = new PriceContext(tenantId: $this->tenantId, currency: 'USD');

        $quote = $resolver->forDisplay($ctx, $this->variantId);

        // Tier (90.00) must win over variant.price (100.00).
        $this->assertSame('90.00', $quote->base->amount);
        $this->assertSame('product_price.tier', $quote->source['base']['rule']);
    }

    public function test_flash_sale_replaces_gross_when_active(): void
    {
        // Seed an active flash sale offering the variant at 70.00.
        $flashId = DB::table('flash_sales')->insertGetId([
            'tenant_id' => $this->tenantId,
            // `flash_sales` has no `name` column (it is translated) and
            // `status` is the int-backed FlashSaleStatus.
            'status' => FlashSaleStatus::ACTIVE->value,
            'published_at' => now()->subDay(),
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'image' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('flash_sale_products')->insert([
            'flash_sale_id' => $flashId,
            'tenant_id' => $this->tenantId,
            'variant_id' => $this->variantId,
            'sale_price' => 70.00,
            'stock_limit' => 100,
            'sold_count' => 0,
            'is_active' => 1,
        ]);

        $resolver = $this->app->make(PriceResolverInterface::class);
        $ctx = new PriceContext(tenantId: $this->tenantId, currency: 'USD');

        // forDisplay runs base + flash sale. The flash sale should replace
        // the gross and record a non-zero discount vs the base.
        $quote = $resolver->forDisplay($ctx, $this->variantId);

        $this->assertSame('70.00', $quote->gross->amount, 'flash sale must override the base gross');
        $this->assertTrue($quote->source['flash_sale']['applied'] ?? false);
        $this->assertSame('20.00', $quote->discount->amount, 'discount = base - flash sale price');
    }

    public function test_wrong_tenant_variant_yields_unresolved_quote(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);
        $ctx = new PriceContext(tenantId: 999, currency: 'USD'); // different tenant

        $quote = $resolver->forDisplay($ctx, $this->variantId);

        // Stage 1 (tenant visibility) must short-circuit; base stays zero.
        $this->assertSame('0.00', $quote->base->amount);
        $this->assertFalse($quote->source['resolved'] ?? true);
    }

    public function test_foreign_parent_cannot_supply_a_regular_tier_for_an_owned_variant(): void
    {
        DB::table('products')->where('id', 1)->update(['tenant_id' => $this->tenantId + 1]);

        $quote = $this->app->make(PriceResolverInterface::class)->forDisplay(
            new PriceContext(tenantId: $this->tenantId), $this->variantId,
        );

        $this->assertFalse($quote->source['resolved'] ?? true);
        $this->assertSame('0.00', $quote->gross->amount);
    }

    public function test_cart_pricing_stops_before_promotion_coupon_or_tax_when_scope_is_missing(): void
    {
        $quote = $this->app->make(PriceResolverInterface::class)->forCart(
            new PriceContext(tenantId: $this->tenantId), $this->variantId + 1,
        );

        $this->assertSame(['resolved' => false], $quote->source);
        $this->assertSame('0.00', $quote->subtotal->amount);
    }

    public function test_paused_variant_or_unpublished_product_cannot_supply_a_regular_tier(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);
        $context = new PriceContext(tenantId: $this->tenantId);
        DB::table('product_variants')->where('id', $this->variantId)->update(['is_active' => 0]);
        $this->assertFalse($resolver->forCart($context, $this->variantId)->source['resolved'] ?? true);

        DB::table('product_variants')->where('id', $this->variantId)->update(['is_active' => 1]);
        DB::table('products')->where('id', 1)->update(['published_at' => null]);
        $this->assertFalse($resolver->forDisplay($context, $this->variantId)->source['resolved'] ?? true);
    }

    public function test_only_active_undated_store_products_keep_legacy_cart_eligibility(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);
        $context = new PriceContext(tenantId: $this->tenantId);
        $parent = DB::table('products')->where('id', 1);
        $parent->update(['published_at' => null]);
        $this->assertSame('90.00', $resolver->forCart($context, $this->variantId)->base->amount);
        $this->assertFalse($resolver->forDisplay($context, $this->variantId)->source['resolved'] ?? true);

        $parent->update(['published_at' => now()->addDay()]);
        $this->assertFalse($resolver->forCart($context, $this->variantId)->source['resolved'] ?? true);
        $parent->update(['published_at' => null, 'vendor_id' => 75]);
        $this->assertFalse($resolver->forCart($context, $this->variantId)->source['resolved'] ?? true);
    }
}
