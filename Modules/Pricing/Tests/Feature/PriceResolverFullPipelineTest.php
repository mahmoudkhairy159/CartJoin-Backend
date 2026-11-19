<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Enums\CouponTypeCode;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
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
 * The promotion stage does apply here. An earlier note in this file claimed
 * `promotions.status` was a string enum the query could never match — the
 * column is an int-backed PromotionStatus, and it was the fixture that wrote
 * the string. With the fixture corrected the stage runs where it should, and
 * the expectations below follow the real chain: flash sale, then promotion,
 * then coupon, then tax.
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

        DB::table('products')->insert([
            'id' => $this->tenantId, 'tenant_id' => $this->tenantId, 'sku' => 'FULLPIPE-PRODUCT', 'slug' => 'fullpipe-product',
            'status' => \Modules\Product\App\Enums\ProductStatus::ACTIVE->value, 'published_at' => now()->subDay(),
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
            // `flash_sales` has no `name` column (it is translated) and
            // `status` is the int-backed FlashSaleStatus.
            'status' => FlashSaleStatus::ACTIVE->value,
            'published_at' => now()->subDay(),
            'allows_stacking' => 1,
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
            'status' => 2, // active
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
            'type' => CouponTypeCode::PERCENTAGE->value,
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

    private function seedTax(string $rate = '10.0000'): void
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

    public function test_legacy_reward_aliases_are_bounded_and_cart_conditions_do_not_discount_lines(): void
    {
        $id = $this->seedPromotion();
        $reward = DB::table('promotion_rewards')->where('promotion_id', $id);
        $reward->update(['reward_type' => 'percentage_off', 'payload_json' => json_encode(['percent' => 25])]);
        $this->assertSame('22.50', $this->cartQuote()->source['promotion']['discount_amount']);

        $reward->update(['reward_type' => 'fixed_amount_off', 'payload_json' => json_encode(['value' => '1000.00'])]);
        $this->assertSame('90.00', $this->cartQuote()->source['promotion']['discount_amount']);

        DB::table('promotion_rules')->where('promotion_id', $id)->update(['condition_type' => 'cart_total_above']);
        $this->assertFalse($this->cartQuote()->source['promotion']['applied']);
    }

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

        // Stage 4: 20% off the running gross of 70.00.
        $this->assertTrue($quote->source['promotion']['applied']);
        $this->assertSame('14.00', $quote->source['promotion']['discount_amount']);

        // Stage 5: 10% off the running gross of 56.00.
        $this->assertTrue($quote->source['coupon']['applied']);
        $this->assertSame($this->couponCode, $quote->source['coupon']['coupon_code']);
        $this->assertSame('5.60', $quote->source['coupon']['discount_amount']);
        $this->assertSame('compound', $quote->source['coupon']['rule']);

        // Stage 6: 10% tax on the post-discount gross of 50.40.
        $this->assertTrue($quote->source['tax']['applied']);
        $this->assertSame('5.04', $quote->tax->amount);

        // Final money: 90.00 base → 70.00 flash → 56.00 after the promotion →
        // 50.40 after the coupon → 55.44 incl. tax.
        $this->assertSame('50.40', $quote->gross->amount);
        $this->assertSame('39.60', $quote->discount->amount, 'flash-sale 20.00 + promotion 14.00 + coupon 5.60');
        $this->assertSame('55.44', $quote->subtotal->amount);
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
        $this->assertSame('80.00', $quote->source['base']['unit_price']);
        $this->assertSame('400.00', $quote->base->amount);
        $this->assertSame(5, $quote->source['base']['quantity']);

        // Flash sale: 70.00 per unit × 5 = 350.00, vs a base line of 400.00.
        $this->assertSame('50.00', $quote->source['flash_sale']['discount_amount']);

        // Promotion: 20% of 350.00 = 70.00 → 280.00. This case seeds a
        // promotion and the pipeline runs it between the flash sale and the
        // coupon; the old expectations skipped straight past it.
        $this->assertSame('70.00', $quote->source['promotion']['discount_amount']);

        // Coupon: 10% of 280.00 = 28.00 → gross 252.00.
        $this->assertSame('28.00', $quote->source['coupon']['discount_amount']);
        $this->assertSame('252.00', $quote->gross->amount);

        // Tax: 10% of 252.00 = 25.20 → subtotal 277.20.
        $this->assertSame('25.20', $quote->tax->amount);
        $this->assertSame('277.20', $quote->subtotal->amount);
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
            'type' => CouponTypeCode::PERCENTAGE->value,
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
