<?php

declare(strict_types=1);

namespace Modules\Commission\App\Support;

use Modules\Commission\App\Enums\TaxTreatment;

/**
 * Reads the commission base/rounding policy from configuration so it can
 * change without rewriting the calculation domain.
 *
 * Defaults follow prompt.md's documented initial business defaults:
 *   - shipping excluded from the base
 *   - tax excluded from the base
 *   - scale 2, half-up
 *   - fixed commission capped at the non-negative base
 */
final class CommissionPolicy
{
    public function includeShipping(): bool
    {
        return (bool) config('commission.base.include_shipping', false);
    }

    public function taxTreatment(): TaxTreatment
    {
        $value = (string) config('commission.base.tax_treatment', 'exclusive');

        return TaxTreatment::isValidValue($value)
            ? TaxTreatment::from($value)
            : TaxTreatment::EXCLUSIVE;
    }

    public function scale(): int
    {
        return (int) config('commission.rounding.scale', CommissionMath::SCALE);
    }

    public function fixedCapAtBase(): bool
    {
        return (bool) config('commission.fixed_cap_at_base', true);
    }

    public function defaultPercentageFallback(): string
    {
        return CommissionMath::normalizeScale((string) config('commission.default_percentage_fallback', '0.00'));
    }
}
