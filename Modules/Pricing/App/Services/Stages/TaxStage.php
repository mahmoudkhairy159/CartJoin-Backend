<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tax\App\Models\Tax;

/**
 * Stage 6: calculate tax per the tenant tax mode and the product's tax class.
 *
 * Tenant tax mode is resolved from config('pricing.tenant_tax_mode', 'exclusive')
 * (research.md R3) — defaults to exclusive. Inclusive mode solves the net
 * backwards from the gross-after-discount. Tax rate comes from the active Tax
 * row for the tenant (and the product's tax_class_id when present).
 *
 * @todo refactor when Modules\Tax ships TaxResolverInterface — replace the
 *       direct Tax query with a contract call.
 */
class TaxStage implements PriceStage
{
    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        $taxMode = (string) config('pricing.tenant_tax_mode', 'exclusive');
        $rate = $this->resolveRate($ctx, $quote->variantId);
        $taxable = $quote->gross; // post-discount gross for this line
        $currency = $ctx->currency;

        if ($rate === null || bccomp($rate, '0', 4) === 0) {
            return $quote->withAmounts(
                tax: Money::zero($currency),
                subtotal: $taxable,
            )->withTaxMode($taxMode)->withSource('tax', [
                'applied' => false,
                'rate' => '0.0000',
                'tax_mode' => $taxMode,
            ]);
        }

        if ($taxMode === 'inclusive') {
            // gross includes tax: net = gross / (1 + rate); tax = gross - net.
            $divisor = bcadd('1', $rate, 4);
            $net = $taxable->div($divisor, 4);
            $taxAmount = new Money(bcsub($taxable->amount, $net->amount, 2), $currency);
            $subtotal = $taxable; // inclusive: subtotal == gross paid
        } else {
            // exclusive: tax = gross × rate; subtotal = gross + tax.
            $taxAmount = $taxable->mul($rate, 4);
            // round tax to 2dp for storage
            $taxAmount = new Money(bcadd($taxAmount->amount, '0', 2), $currency);
            $subtotal = $taxable->add($taxAmount);
        }

        return $quote->withAmounts(
            tax: $taxAmount,
            subtotal: $subtotal,
        )->withTaxMode($taxMode)->withSource('tax', [
            'applied' => true,
            'rate' => $rate,
            'tax_mode' => $taxMode,
            'tax_amount' => $taxAmount->amount,
            'tax_class_id' => $this->taxClassIdFor($quote->variantId),
        ]);
    }

    private function resolveRate(PriceContext $ctx, int $variantId): ?string
    {
        $taxClassId = $this->taxClassIdFor($variantId);

        $tax = Tax::query()
            ->where('tenant_id', $ctx->tenantId)
            ->where('is_active', true)
            ->when($taxClassId, fn ($q) => $q->where('tax_class_id', $taxClassId))
            ->orderByDesc('id')
            ->first();

        if (! $tax) {
            // Fall back to any active tenant tax if no class-specific row.
            $tax = Tax::query()
                ->where('tenant_id', $ctx->tenantId)
                ->where('is_active', true)
                ->orderByDesc('id')
                ->first();
        }

        return $tax ? (string) $tax->rate : null;
    }

    private function taxClassIdFor(int $variantId): ?int
    {
        $productId = ProductVariant::query()->where('id', $variantId)->value('product_id');

        if (! $productId) {
            return null;
        }

        $taxClassId = Product::query()->where('id', $productId)->value('tax_class_id');

        return $taxClassId ? (int) $taxClassId : null;
    }
}
