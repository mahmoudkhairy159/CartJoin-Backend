<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Unit;

use InvalidArgumentException;
use Modules\Pricing\App\DTOs\Money;
use Tests\TestCase;

/**
 * Money value object — bcmath arithmetic, no float contamination.
 * Backs spec Success Criterion "All money fields are DECIMAL(10,2); no float
 * arithmetic — bcmath only" and research.md R1.
 */
class MoneyTest extends TestCase
{
    public function test_add_uses_bcmath_at_scale_2(): void
    {
        $a = new Money('19.99', 'USD');
        $b = new Money('0.01', 'USD');

        $this->assertSame('20.00', $a->add($b)->amount);
    }

    public function test_sub_does_not_produce_float_artifacts(): void
    {
        $a = new Money('0.30', 'USD');
        $b = new Money('0.10', 'USD');

        // Float arithmetic would yield 0.19999...; bcmath yields '0.20'.
        $this->assertSame('0.20', $a->sub($b)->amount);
    }

    public function test_mul_applies_percentage_factor(): void
    {
        $gross = new Money('100.00', 'USD');

        // 15% tax
        $tax = $gross->mul('0.15');

        $this->assertSame('15.00', $tax->amount);
    }

    public function test_mul_respects_intermediate_scale_for_tax(): void
    {
        $gross = new Money('33.33', 'USD');

        // 4dp intermediate then caller rounds — verifies scale param works.
        $tax = $gross->mul('0.15', 4);

        $this->assertSame('4.9995', $tax->amount);
    }

    public function test_div_solves_inclusive_tax_backwards(): void
    {
        // Inclusive: gross 23.00 includes 15% tax. net = 23 / 1.15 = 20.
        $gross = new Money('23.00', 'USD');
        $net = $gross->div('1.15', 2);

        $this->assertSame('20.00', $net->amount);
    }

    public function test_clamp_to_zero_on_negative(): void
    {
        $negative = new Money('-5.00', 'USD');

        $this->assertTrue($negative->isNegative());
        $this->assertSame('0.00', $negative->clampToZero()->amount);
    }

    public function test_throws_on_currency_mismatch(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money('10.00', 'USD'))->add(new Money('5.00', 'EUR'));
    }

    public function test_throws_on_invalid_amount_string(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Money('not-a-number', 'USD');
    }

    public function test_throws_on_division_by_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money('10.00', 'USD'))->div('0', 2);
    }
}
