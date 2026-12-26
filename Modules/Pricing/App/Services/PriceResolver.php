<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use Illuminate\Support\Facades\Log;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\Contracts\ProductPriceRepositoryInterface;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Pricing\App\Services\Stages\BasePriceStage;
use Modules\Pricing\App\Services\Stages\CouponStage;
use Modules\Pricing\App\Services\Stages\FlashSaleStage;
use Modules\Pricing\App\Services\Stages\PromotionStage;
use Modules\Pricing\App\Services\Stages\TaxStage;

/**
 * Orchestrates the 6-stage price resolution pipeline.
 *
 *   forDisplay: stages 1-3 (tenant/vendor validation → base → flash sale)
 *   forCart:    full 6-stage pipeline (adds promotion → coupon → tax)
 *
 * Both paths compute eligibility from current server state. Flash sale time
 * boundaries and reservations can change between two reads.
 */
class PriceResolver implements PriceResolverInterface
{
    public function __construct(
        protected BasePriceStage $basePriceStage,
        protected FlashSaleStage $flashSaleStage,
        protected PromotionStage $promotionStage,
        protected CouponStage $couponStage,
        protected TaxStage $taxStage,
        private readonly ProductPriceRepositoryInterface $prices,
        private readonly ContractCatalogInterface $catalog,
    ) {}

    public function forDisplay(PriceContext $ctx, int $variantId): PriceQuote
    {
        return $this->runDisplay($ctx, $variantId);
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
        if (($seed->source['resolved'] ?? true) === false) {
            return $seed;
        }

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
        $seed = $this->seedQuote($ctx, $variantId, allowUndatedStoreProduct: true);
        if (($seed->source['resolved'] ?? true) === false) {
            return $seed;
        }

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
    protected function seedQuote(PriceContext $ctx, int $variantId, bool $allowUndatedStoreProduct = false): PriceQuote
    {
        $currency = $ctx->currency;

        if (! $this->prices->tenantExists($ctx->tenantId)) {
            Log::warning('PriceResolver: unknown tenant', ['tenant_id' => $ctx->tenantId]);

            return $this->emptyQuote($variantId, $currency);
        }

        $productId = $this->prices->quoteProductId($ctx, $variantId, $allowUndatedStoreProduct);
        if ($productId === null || ! $this->catalogAllows($ctx, $productId)) {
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

    private function catalogAllows(PriceContext $ctx, int $productId): bool
    {
        $buyer = $ctx->contractBuyer ?? $this->catalog->buyer($ctx->tenantId, $ctx->guestBuyer ? null : $ctx->userId);

        return $this->catalog->canSee($ctx->tenantId, $productId, $buyer);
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
}
