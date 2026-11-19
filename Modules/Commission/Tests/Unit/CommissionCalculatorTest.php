<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Unit;

use Modules\Commission\App\Calculators\CommissionCalculator;
use Modules\Commission\App\DTOs\CommissionBase;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\TaxTreatment;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Support\CommissionPolicy;
use Tests\TestCase;

/**
 * Backs spec US3 calculation rules: percentage, fixed, fixed cap at base,
 * zero base, half-up rounding at the cent boundary, determinism.
 *
 * Asserts STRING arithmetic everywhere — never float contamination.
 */
class CommissionCalculatorTest extends TestCase
{
    private function rate(
        CommissionRuleType $type,
        string $value,
        ?int $currencyId = null,
        ?string $fixedAmount = null,
        ?string $minimumAmount = null,
    ): ResolvedRate {
        return new ResolvedRate(
            type: $type,
            value: $value,
            source: CommissionResolutionSource::TENANT_RULE,
            ruleId: 1,
            priority: 0,
            specificity: 1,
            trace: [],
            currencyId: $currencyId,
            fixedAmount: $fixedAmount,
            minimumAmount: $minimumAmount,
        );
    }

    private function base(string $amount): CommissionBase
    {
        return new CommissionBase(
            lineGross: $amount,
            lineTax: '0.00',
            lineNet: $amount,
            shippingShare: '0.00',
            base: $amount,
            taxTreatment: TaxTreatment::EXCLUSIVE,
            includeShipping: false,
        );
    }

    public function test_percentage_calculation(): void
    {
        $calc = new CommissionCalculator(new CommissionPolicy);
        $result = $calc->calculate($this->rate(CommissionRuleType::PERCENTAGE, '12.50'), $this->base('100.00'), 1);

        $this->assertSame('12.50', $result->amount);
        $this->assertSame('12.50', $result->percentage);
    }

    public function test_percentage_half_up_rounding_at_cent_boundary(): void
    {
        // 100.00 × 12.505% ÷ 100 = 12.505 → half-up → 12.51
        $calc = new CommissionCalculator(new CommissionPolicy);
        $result = $calc->calculate($this->rate(CommissionRuleType::PERCENTAGE, '12.505'), $this->base('100.00'), 1);

        $this->assertSame('12.51', $result->amount);
    }

    public function test_fixed_calculation(): void
    {
        $calc = new CommissionCalculator(new CommissionPolicy);
        $result = $calc->calculate($this->rate(CommissionRuleType::FIXED, '5.00'), $this->base('100.00'), 1);

        $this->assertSame('5.00', $result->amount);
        $this->assertNull($result->percentage);
    }

    public function test_fixed_capped_at_base(): void
    {
        // fixed 50.00 against a base of 20.00 → must return 20.00, not 50.00
        $calc = new CommissionCalculator(new CommissionPolicy);
        $result = $calc->calculate($this->rate(CommissionRuleType::FIXED, '50.00'), $this->base('20.00'), 1);

        $this->assertSame('20.00', $result->amount);
    }

    public function test_zero_base_returns_zero_commission(): void
    {
        $calc = new CommissionCalculator(new CommissionPolicy);
        $result = $calc->calculate($this->rate(CommissionRuleType::PERCENTAGE, '12.50'), $this->base('0.00'), 1);

        $this->assertSame('0.00', $result->amount);
    }

    public function test_negative_base_returns_zero_commission(): void
    {
        $calc = new CommissionCalculator(new CommissionPolicy);
        $result = $calc->calculate($this->rate(CommissionRuleType::PERCENTAGE, '12.50'), $this->base('-10.00'), 1);

        $this->assertSame('0.00', $result->amount);
    }

    public function test_determinism_across_repeated_runs(): void
    {
        $calc = new CommissionCalculator(new CommissionPolicy);
        $rate = $this->rate(CommissionRuleType::PERCENTAGE, '7.75');
        $base = $this->base('249.99');

        $first = $calc->calculate($rate, $base, 1)->amount;
        for ($i = 0; $i < 50; $i++) {
            $this->assertSame($first, $calc->calculate($rate, $base, 1)->amount);
        }
    }

    public function test_percentage_calculation_does_not_contaminate_with_floats(): void
    {
        // 0.30 × 12.50% ÷ 100 — float would produce 0.0375 (ok) but at the
        // cent boundary float arithmetic risks 0.04 vs 0.03. bcmath gives 0.04.
        $calc = new CommissionCalculator(new CommissionPolicy);
        $result = $calc->calculate($this->rate(CommissionRuleType::PERCENTAGE, '12.50'), $this->base('0.30'), 1);

        $this->assertSame('0.04', $result->amount);
    }

    public function test_flat_and_percentage_uses_exact_rounding_then_minimum(): void
    {
        $calc = new CommissionCalculator(new CommissionPolicy);
        $rate = $this->rate(CommissionRuleType::PERCENTAGE, '12.50', 2, '0.05', '0.08');

        $this->assertSame('0.09', $calc->calculate($rate, $this->base('0.30'), 2)->amount);
        $this->assertSame('0.08', $calc->calculate($rate, $this->base('0.16'), 2)->amount);
        $this->assertSame('0.07', $calc->calculate($rate, $this->base('0.07'), 2)->amount);
        $this->assertSame('0.00', $calc->calculate($rate, $this->base('0.00'), 2)->amount);
    }

    public function test_currency_scoped_fixed_fees_stay_capped_even_with_legacy_cap_disabled(): void
    {
        config()->set('commission.fixed_cap_at_base', false);
        $calc = new CommissionCalculator(new CommissionPolicy);
        $legacy = $this->rate(CommissionRuleType::FIXED, '50.00');
        $currencyBound = $this->rate(CommissionRuleType::FIXED, '50.00', 2);

        $this->assertSame('50.00', $calc->calculate($legacy, $this->base('20.00'), 2)->amount);
        $this->assertSame('20.00', $calc->calculate($currencyBound, $this->base('20.00'), 2)->amount);
    }

    public function test_mismatched_currency_is_never_converted(): void
    {
        $calc = new CommissionCalculator(new CommissionPolicy);
        $rate = $this->rate(CommissionRuleType::PERCENTAGE, '12.50', 2, '0.05');

        $this->expectException(InvalidTenantRelationshipException::class);

        $calc->calculate($rate, $this->base('10.00'), 3);
    }
}
