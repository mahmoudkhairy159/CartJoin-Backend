<?php

declare(strict_types=1);

namespace Modules\Commission\App\Calculators;

use Modules\Commission\App\DTOs\CalculatedCommission;
use Modules\Commission\App\DTOs\CommissionBase;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Exceptions\UnsupportedCurrencyPrecisionException;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Commission\App\Support\CommissionPolicy;

/**
 * Applies a resolved rate to a commission base.
 *
 *   Percentage:  commission = base × percentage ÷ 100
 *   Fixed:       commission = value (per item), capped at the non-negative base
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

        if (CommissionMath::cmp($base->base, '0') <= 0) {
            // Zero or negative base — commission is zero.
            return new CalculatedCommission(
                base: $base,
                amount: '0.00',
                percentage: $rate->type === CommissionRuleType::PERCENTAGE ? $rate->value : null,
                type: $rate->type,
                value: $rate->value,
                currencyId: $currencyId,
            );
        }

        $amount = match ($rate->type) {
            CommissionRuleType::PERCENTAGE => CommissionMath::percentage($base->base, $rate->value),
            CommissionRuleType::FIXED => $this->applyFixed($rate->value, $base->base),
        };

        $amount = CommissionMath::normalizeScale($amount);

        return new CalculatedCommission(
            base: $base,
            amount: $amount,
            percentage: $rate->type === CommissionRuleType::PERCENTAGE ? $rate->value : null,
            type: $rate->type,
            value: $rate->value,
            currencyId: $currencyId,
        );
    }

    /**
     * Fixed commission per item, optionally capped at the non-negative base.
     * Never allows a positive fixed commission to exceed the base.
     */
    private function applyFixed(string $value, string $base): string
    {
        if (! $this->policy->fixedCapAtBase()) {
            return CommissionMath::num($value);
        }

        // A fixed amount larger than the base is capped; never let the
        // vendor position go negative.
        return CommissionMath::cmp($value, $base) > 0
            ? $base
            : CommissionMath::num($value);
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
