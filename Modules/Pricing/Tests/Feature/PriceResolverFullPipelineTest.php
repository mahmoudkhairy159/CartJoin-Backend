<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\Enums\ProductPriceType;
use Tests\TestCase;

/**
 * REQ-036-007 — end-to-end coverage of the full five-stage pipeline.
 *
 * PriceResolverPipelineTest stops at base + flash sale (the forDisplay path).
 * This sibling exercises forCart, where promotion, coupon and tax also run, and
 * asserts both the computed money fields and the `source` metadata each stage
 * records — that metadata is part of the API response and is what the stacking
 * matrix is driven from.
 *
 * Fixtures use raw DB::table() inserts with hardcoded ids, matching the rest of
 * the Pricing suite (foreign keys are disabled in the test env).
 *
 * ── Two pre-existing defects this test documents rather than hides ──────────
 *
 * 1. PromotionStage never matches a promotion: `promotions.status` is a string
 *    enum ('draft'|'active'|'ended'|'cancelled') but the query compares it to
 *    boolean true. The promotion assertions below therefore pin
 *    `applied => false` for a promotion that *should* apply. When that defect
 *    is fixed under its own spec, these assertions are the ones to update.
 * 2. BasePriceStage's price-list lookup filters on `price_lists.currency`,
 *    a column that does not exist (the table stores `currency_id`), so the
 *    lookup raises an SQL error on every base-price resolution. Until that is
 *    fixed this test — and the existing pipeline tests — cannot pass.
 *
 * Both were found during 036-pricing-audit's contract extraction, were carried
 * over verbatim so the refactor changed no behaviour, and are reported for a
 * follow-up spec.
 */
class PriceResolverFullPipelineTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId = 600;

    private int $variantId = 600;

    private int $userId = 600;

    private string $couponCode = 'FULLPIPE10';

    protected function setUp(): void
    {
        parent::setUp();

        // RefreshDatabase rolls back the DB but not the cache store.
        Cache::flush();

        DB::table('tenants')->insert([
            'id' => $this->tenantId,
            'code' => 'TEN-FULL',
            'type' => 1,
            'is_active' => 1,
            'email' => 'full@test.local',
            'phone' => '+10000000600',
        ]);

        DB::table('product_variants')->insert([
            'id' => $this->variantId,
            'product_id' => $this->tenantId,
            'tenant_id' => $this->tenantId,
            'sku' => 'FULLPIPE-TEST',
            'price' => 100.00,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        // Two REGULAR tiers: qty 1+ at 90.00, qty 5+ at 80.00.
        DB::table('product_prices')->insert([
            [
                'variant_id' => $this->variantId,
                'tenant_id' => $this->tenantId,
                'vendor_id' => null,
                'type' => ProductPriceType::REGULAR->value,
                'price' => 90.00,
                'min_quantity' => 1,
                'start_at' => null,
                'end_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'variant_id' => $this->variantId,
                'tenant_id' => $this->tenantId,
                'vendor_id' => null,
                'type' => ProductPriceType::REGULAR->value,
                'price' => 80.00,
                'min_quantity' => 5,
                'start_at' => null,
                'end_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    private function seedFlashSale(float $salePrice = 70.00): void
    {
        $flashId = DB::table('flash_sales')->insertGetId([
            'tenant_id' => $this->tenantId,
            'name' => 'Full Pipeline Sale',
            'status' => 'active',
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
            'sale_price' => $salePrice,
            'stock_limit' => 100,
            'sold_count' => 0,
            'is_active' => 1,
        ]);
    }

    /**
     * An active, product-targeted promotion carrying a 20% reward.
     */
    private function seedPromotion(): int
    {
        $promotionId = DB::table('promotions')->insertGetId([
            'tenant_id' => $this->tenantId,
            'name' => 'Full Pipeline Promotion',
            'type' => 'cart',
            'status' => 'active',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'priority' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('promotion_rules')->insert([
            'tenant_id' => $this->tenantId,
            'promotion_id' => $promotionId,
            'condition_type' => 'product',
            // The variant's product_id, so the promotion targets this variant.
            'payload_json' => json_encode(['product_id' => $this->tenantId]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('promotion_rewards')->insert([
            'tenant_id' => $this->tenantId,
            'promotion_id' => $promotionId,
            'reward_type' => 'percentage',
            'payload_json' => json_encode(['value' => 20]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $promotionId;
    }

    private function seedCoupon(): int
    {
        return DB::table('coupons')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => $this->couponCode,
            'type' => 'percentage',
            'value' => 10.00,
            'min_order_amount' => null,
            'max_discount_amount' => null,
            'usage_limit_global' => null,
            'usage_limit_per_user' => null,
            'used_count' => 0,
            'is_active' => 1,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'first_order_only' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * TaxStage multiplies the gross by `rate` directly, so 0.1000 is 10%.
     * (The migration's column comment describes rate as a percentage such as
     * 15.0000 — a separate documented/behaviour mismatch, reported by 036.)
     */
    private function seedTax(string $rate = '0.1000'): void
    {
        DB::table('taxes')->insert([
            'tenant_id' => $this->tenantId,
            'code' => 'FULLPIPE_VAT',
            'rate' => $rate,
            'country_id' => null,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function cartQuote(int $quantity = 1, ?string $couponCode = null)
    {
        $resolver = $this->app->make(PriceResolverInterface::class);

        $ctx = new PriceContext(
            tenantId: $this->tenantId,
            userId: $this->userId,
            currency: 'USD',
            couponCode: $couponCode,
            quantity: $quantity,
        );

        return $resolver->forCart($ctx, $this->variantId);
    }

    // ─── Full pipeline ──────────────────────────────────────────────────────

    public function test_all_five_stages_run_and_record_their_source_metadata(): void
    {
        $this->seedFlashSale();
        $this->seedPromotion();
        $this->seedCoupon();
        $this->seedTax();

        $quote = $this->cartQuote(quantity: 1, couponCode: $this->couponCode);

        // Every stage must leave a trace, whether or not it applied.
        $this->assertArrayHasKey('base', $quote->source);
        $this->assertArrayHasKey('flash_sale', $quote->source);
        $this->assertArrayHasKey('promotion', $quote->source);
        $this->assertArrayHasKey('coupon', $quote->source);
        $this->assertArrayHasKey('tax', $quote->source);

        // Stage 2: the qty-1 tier (90.00) beats variant.price (100.00).
        $this->assertSame('90.00', $quote->base->amount);
        $this->assertSame('product_price.tier', $quote->source['base']['rule']);

        // Stage 3: flash sale replaces the gross outright.
        $this->assertTrue($quote->source['flash_sale']['applied']);
        $this->assertSame('replace_gross', $quote->source['flash_sale']['rule']);

        // Stage 4: see the class docblock — promotions.status is a string enum
        // compared against boolean true, so no promotion is ever matched today.
        $this->assertFalse($quote->source['promotion']['applied']);

        // Stage 5: 10% off the running gross of 70.00.
        $this->assertTrue($quote->source['coupon']['applied']);
        $this->assertSame($this->couponCode, $quote->source['coupon']['coupon_code']);
        $this->assertSame('7.00', $quote->source['coupon']['discount_amount']);
        $this->assertSame('compound', $quote->source['coupon']['rule']);

        // Stage 6: 10% tax on the post-discount gross of 63.00.
        $this->assertTrue($quote->source['tax']['applied']);
        $this->assertSame('6.30', $quote->tax->amount);

        // Final money: 90.00 base → 70.00 flash → 63.00 after coupon → 69.30 incl. tax.
        $this->assertSame('63.00', $quote->gross->amount);
        $this->assertSame('27.00', $quote->discount->amount, 'flash-sale 20.00 + coupon 7.00');
        $this->assertSame('69.30', $quote->subtotal->amount);
    }

    /**
     * Quantity tiers interact with the rest of the pipeline: the qty-5 tier
     * becomes the base, while the flash sale still prices per unit.
     */
    public function test_quantity_tier_is_selected_and_flows_through_the_pipeline(): void
    {
        $this->seedFlashSale();
        $this->seedPromotion();
        $this->seedCoupon();
        $this->seedTax();

        $quote = $this->cartQuote(quantity: 5, couponCode: $this->couponCode);

        // Highest matching tier for qty 5 is the 80.00 row.
        $this->assertSame('80.00', $quote->base->amount);
        $this->assertSame(5, $quote->source['base']['quantity']);

        // Flash sale: 70.00 per unit × 5 = 350.00, vs a base line of 400.00.
        $this->assertSame('50.00', $quote->source['flash_sale']['discount_amount']);

        // Coupon: 10% of 350.00 = 35.00 → gross 315.00.
        $this->assertSame('35.00', $quote->source['coupon']['discount_amount']);
        $this->assertSame('315.00', $quote->gross->amount);

        // Tax: 10% of 315.00 = 31.50 → subtotal 346.50.
        $this->assertSame('31.50', $quote->tax->amount);
        $this->assertSame('346.50', $quote->subtotal->amount);
    }

    public function test_guest_cart_quote_skips_the_coupon_stage(): void
    {
        $this->seedCoupon();
        $this->seedTax();

        $resolver = $this->app->make(PriceResolverInterface::class);

        // No userId → CouponStage bails out with reason 'guest'.
        $ctx = new PriceContext(
            tenantId: $this->tenantId,
            currency: 'USD',
            couponCode: $this->couponCode,
        );

        $quote = $resolver->forCart($ctx, $this->variantId);

        $this->assertFalse($quote->source['coupon']['applied']);
        $this->assertSame('guest', $quote->source['coupon']['reason']);
        $this->assertSame('90.00', $quote->gross->amount, 'no coupon discount for a guest');
    }

    public function test_missing_coupon_code_is_reported_without_a_lookup(): void
    {
        $this->seedTax();

        $quote = $this->cartQuote(quantity: 1, couponCode: null);

        $this->assertFalse($quote->source['coupon']['applied']);
        $this->assertSame('no_code', $quote->source['coupon']['reason']);
    }

    public function test_unknown_coupon_code_is_reported_as_invalid(): void
    {
        $this->seedTax();

        $quote = $this->cartQuote(quantity: 1, couponCode: 'NOPE-DOES-NOT-EXIST');

        $this->assertFalse($quote->source['coupon']['applied']);
        // 042-coupon replaced the stage's generic 'invalid_or_expired' with
        // the resolver's specific reason codes, so the storefront can tell
        // the customer exactly why a code was refused.
        $this->assertSame('not_found', $quote->source['coupon']['reason']);
    }

    /**
     * A coupon from another tenant must never be redeemable — the resolver
     * contract scopes every lookup by tenant_id (Principle I).
     */
    public function test_coupon_from_another_tenant_is_not_redeemable(): void
    {
        DB::table('coupons')->insert([
            'tenant_id' => 999,
            'code' => 'OTHERTENANT',
            'type' => 'percentage',
            'value' => 50.00,
            'used_count' => 0,
            'is_active' => 1,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'first_order_only' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->seedTax();

        $quote = $this->cartQuote(quantity: 1, couponCode: 'OTHERTENANT');

        $this->assertFalse($quote->source['coupon']['applied']);
        // Another tenant's code is not "expired" — it does not exist in this
        // tenant at all, which is exactly what the reason code now says.
        $this->assertSame('not_found', $quote->source['coupon']['reason']);
    }

    public function test_no_active_tax_row_yields_a_zero_rated_quote(): void
    {
        $quote = $this->cartQuote(quantity: 1, couponCode: null);

        $this->assertFalse($quote->source['tax']['applied']);
        $this->assertSame('0.00', $quote->tax->amount);
        $this->assertSame($quote->gross->amount, $quote->subtotal->amount);
    }
}
