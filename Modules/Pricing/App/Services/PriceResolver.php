<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use App\Traits\CacheTrait;
use Illuminate\Support\Facades\Log;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Pricing\App\Services\Stages\BasePriceStage;
use Modules\Pricing\App\Services\Stages\CouponStage;
use Modules\Pricing\App\Services\Stages\FlashSaleStage;
use Modules\Pricing\App\Services\Stages\PromotionStage;
use Modules\Pricing\App\Services\Stages\TaxStage;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

/**
 * Orchestrates the 6-stage price resolution pipeline.
 *
 *   forDisplay: stages 1-3 (tenant/vendor validation → base → flash sale)
 *   forCart:    full 6-stage pipeline (adds promotion → coupon → tax)
 *
 * forDisplay is cacheable per tenant/currency/segment/qty; forCart is NEVER
 * cached and never trusts client totals (spec REQ-017-001, research.md R5).
 */
class PriceResolver implements PriceResolverInterface
{
    use CacheTrait;

    public function __construct(
        protected BasePriceStage $basePriceStage,
        protected FlashSaleStage $flashSaleStage,
        protected PromotionStage $promotionStage,
        protected CouponStage $couponStage,
        protected TaxStage $taxStage,
    ) {}

    public function forDisplay(PriceContext $ctx, int $variantId): PriceQuote
    {
        $key = $this->displayCacheKey($ctx, $variantId);
        $cached = $this->getCache($key);

        if ($cached !== null) {
            return $cached;
        }

        $quote = $this->runDisplay($ctx, $variantId);
        $ttl = now()->addSeconds((int) config('pricing.display_cache_ttl', 300));
        $this->setCache($key, $quote, $ttl);

        return $quote;
    }

    public function forCart(PriceContext $ctx, int $variantId): PriceQuote
    {
        return $this->runFull($ctx, $variantId);
    }

    /**
     * Display pipeline: validation + base + flash sale (no promotion/coupon/tax).
     */
    protected function runDisplay(PriceContext $ctx, int $variantId): PriceQuote
    {
        $seed = $this->seedQuote($ctx, $variantId);

        return ($this->flashSaleStage)(
            ($this->basePriceStage)($seed, $ctx),
            $ctx
        );
    }

    /**
     * Full cart pipeline: validation + base + flash + promotion + coupon + tax.
     */
    protected function runFull(PriceContext $ctx, int $variantId): PriceQuote
    {
        $seed = $this->seedQuote($ctx, $variantId);

        $quote = ($this->basePriceStage)($seed, $ctx);
        $quote = ($this->flashSaleStage)($quote, $ctx);
        $quote = ($this->promotionStage)($quote, $ctx);
        $quote = ($this->couponStage)($quote, $ctx);
        $quote = ($this->taxStage)($quote, $ctx);

        return $quote;
    }

    /**
     * Stage 1: validate tenant + vendor visibility and seed the quote.
     * Returns a zero quote the BasePriceStage will populate. Unpublished
     * variants or unknown tenants short-circuit to a zero quote.
     */
    protected function seedQuote(PriceContext $ctx, int $variantId): PriceQuote
    {
        $currency = $ctx->currency;

        if (! $this->tenantExists($ctx->tenantId)) {
            Log::warning('PriceResolver: unknown tenant', ['tenant_id' => $ctx->tenantId]);

            return $this->emptyQuote($variantId, $currency);
        }

        $variant = ProductVariant::query()
            ->where('id', $variantId)
            ->where('tenant_id', $ctx->tenantId)
            ->first();

        if (! $variant) {
            // Wrong tenant / unpublished → 404-equivalent at the resolver layer.
            return $this->emptyQuote($variantId, $currency);
        }

        // Vendor visibility check (only when context is vendor-scoped).
        if ($ctx->vendorId && $variant->product?->vendor_id !== null
            && (int) $variant->product->vendor_id !== $ctx->vendorId) {
            return $this->emptyQuote($variantId, $currency);
        }

        return new PriceQuote(
            variantId: $variantId,
            base: Money::zero($currency),
            gross: Money::zero($currency),
            discount: Money::zero($currency),
            tax: Money::zero($currency),
            subtotal: Money::zero($currency),
            currency: $currency,
        );
    }

    protected function tenantExists(int $tenantId): bool
    {
        return Tenant::query()->where('id', $tenantId)->exists();
    }

    protected function emptyQuote(int $variantId, string $currency): PriceQuote
    {
        $zero = Money::zero($currency);

        return new PriceQuote(
            variantId: $variantId,
            base: $zero,
            gross: $zero,
            discount: $zero,
            tax: $zero,
            subtotal: $zero,
            currency: $currency,
            source: ['resolved' => false],
        );
    }

    protected function displayCacheKey(PriceContext $ctx, int $variantId): string
    {
        // Feature 074: segment by userId (was always-null userGroupId, which
        // made every user share the 'guest' cache slot — a cross-segment leak
        // risk once price-list overrides actually apply).
        $segment = $ctx->userId ?? 'guest';

        return "price:display:{$ctx->tenantId}:{$variantId}:{$ctx->currency}:{$segment}:{$ctx->quantity}";
    }
}
