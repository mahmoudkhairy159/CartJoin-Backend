<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Core\App\Support\MoneyMath;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Tax\App\Contracts\TaxResolverInterface;

/**
 * Stage 6: calculate tax per the tenant tax mode.
 *
 * Tenant tax mode is resolved from config('pricing.tenant_tax_mode', 'exclusive')
 * (research.md R3) — defaults to exclusive. Inclusive mode solves the net
 * backwards from the gross-after-discount. The tax rate comes from the
 * active general Tax row for the tenant, resolved through the producer-owned
 * TaxResolverInterface (REQ-054-002/003, constitution Principle II) — Tax
 * owns the rate rows, so Tax owns the contract Pricing calls. No
 * Modules\Tax\App\Models import remains in this file.
 *
 * Rounding: bcmath truncates, so every intermediate product/quotient is
 * computed at a higher scale and then rounded HALF UP to the cent through
 * MoneyMath (BE-1). Truncating understated tax on every line — 14% of 9.99
 * was stored as 1.39 instead of 1.40. Inclusive mode derives the net by
 * rounding it half up and takes tax as the exact residual
 * (net + tax == gross always).
 *
 * Scope: general per-tenant rate only. The historical class-specific lookup
 * (querying taxes by a tax_class_id column that never existed on the taxes
 * table) is removed entirely (REQ-054-004); products.tax_class_id is a
 * dormant schema-ready column pending a future tax-class feature and is no
 * longer read here for rate resolution or telemetry.
 */
class TaxStage implements PriceStage
{
    public function __construct(
        private readonly TaxResolverInterface $taxResolver,
    ) {}

    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        $taxMode = (string) config('pricing.tenant_tax_mode', 'exclusive');
        // `taxes.rate` is stored as a PERCENT (e.g. `14.0000` = 14% VAT).
        // Both branches below assume a fraction (×0.14, ÷1.14) — normalize
        // once here or exclusive tax bills rate-times the subtotal
        // (8,900 × 14 = 124,600) and inclusive back-solves ÷15.
        $rawRate = $this->taxResolver->resolveRate($ctx->tenantId);
        $rate = $rawRate === null ? null : bcdiv($rawRate, '100', 6);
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
            // gross includes tax: net = round_half_up(gross / (1 + rate), 2);
            // tax = gross − net, so net + tax == gross exactly.
            $divisor = bcadd('1', $rate, 4);
            $netAmount = MoneyMath::roundHalfUp(bcdiv($taxable->amount, $divisor, 10), 2);
            $taxAmount = new Money(bcsub($taxable->amount, $netAmount, 2), $currency);
            $subtotal = $taxable; // inclusive: subtotal == gross paid
        } else {
            // exclusive: tax = round_half_up(gross × rate, 2); subtotal = gross + tax.
            $taxAmount = new Money(MoneyMath::roundHalfUp(bcmul($taxable->amount, $rate, 10), 2), $currency);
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
        ]);
    }
}
