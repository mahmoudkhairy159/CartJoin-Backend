<?php

declare(strict_types=1);

namespace Modules\Commission\App\Calculators;

use Modules\Commission\App\DTOs\CalculatedCommission;
use Modules\Commission\App\DTOs\CommissionBase;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Exceptions\UnsupportedCurrencyPrecisionException;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Commission\App\Support\CommissionPolicy;

/**
 * Applies a resolved rate to a commission base.
 *
 * Currency-specific money is assessed once per order line. The minimum
 * applies after adding the flat component, and the positive base caps the fee.
 *
 * See research.md R6 — scale 2, half-up, bcmath only.
 */
final class CommissionCalculator
{
    public function __construct(
        private readonly CommissionPolicy $policy,
    ) {}

    /**
     * @throws UnsupportedCurrencyPrecisionException when the currency needs a scale other than 2
     */
    public function calculate(ResolvedRate $rate, CommissionBase $base, int $currencyId): CalculatedCommission
    {
        $this->guardCurrencyScale($currencyId);
        if ($rate->currencyId !== null && $rate->currencyId !== $currencyId) {
            throw InvalidTenantRelationshipException::for('currency', $currencyId);
        }

        $amount = '0.00';
        if (CommissionMath::cmp($base->base, '0') > 0) {
            $amount = match ($rate->type) {
                CommissionRuleType::PERCENTAGE => CommissionMath::add(
                    CommissionMath::percentage($base->base, $rate->value),
                    $rate->fixedAmount,
                ),
                CommissionRuleType::FIXED => $rate->value,
            };
            if ($rate->minimumAmount !== null && CommissionMath::cmp($amount, $rate->minimumAmount) < 0) {
                $amount = $rate->minimumAmount;
            }
            // Keep the pre-existing cap setting for unscoped legacy fixed rules.
            if (($rate->currencyId !== null || $this->policy->fixedCapAtBase())
                && CommissionMath::cmp($amount, $base->base) > 0) {
                $amount = $base->base;
            }
        }

        return new CalculatedCommission(
            base: $base,
            amount: CommissionMath::normalizeScale($amount),
            percentage: $rate->type === CommissionRuleType::PERCENTAGE ? $rate->value : null,
            type: $rate->type,
            value: $rate->value,
            currencyId: $currencyId,
        );
    }

    /**
     * Every money column on the platform is decimal(_, 2); currencies has no
     * precision column. Guard the day a non-2-dp currency arrives rather
     * than silently rounding it wrong.
     */
    private function guardCurrencyScale(int $currencyId): void
    {
        $scale = $this->policy->scale();
        if ($scale !== CommissionMath::SCALE) {
            throw new UnsupportedCurrencyPrecisionException($currencyId);
        }
    }
}
