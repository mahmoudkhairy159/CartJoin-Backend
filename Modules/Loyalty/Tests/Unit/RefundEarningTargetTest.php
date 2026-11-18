<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Unit;

use Modules\Loyalty\App\Support\RefundEarningTarget;
use PHPUnit\Framework\TestCase;

final class RefundEarningTargetTest extends TestCase
{
    public function test_original_base_floor_is_applied_before_the_snapshotted_tier_multiplier(): void
    {
        $target = (new RefundEarningTarget)->remaining(2, ['paid_basis_minor' => 199, 'qualifying_spend_minor' => 199,
            'numerator' => 1, 'denominator' => 1, 'tier_multiplier_numerator' => 2, 'tier_multiplier_denominator' => 1],
            ['amount_minor' => 100]);
        self::assertSame(0, $target['points']);
        self::assertSame(0, $target['base_points']);
        self::assertSame(99, $target['spend_minor']);
    }

    public function test_a_full_physical_return_removes_earning_even_when_a_fee_is_retained(): void
    {
        $target = (new RefundEarningTarget)->remaining(100, ['paid_basis_minor' => 10000, 'qualifying_spend_minor' => 10000,
            'numerator' => 1, 'denominator' => 1], ['amount_minor' => 5000, 'original_quantity' => 2, 'refunded_quantity' => 2]);
        self::assertSame(0, $target['points']);
        self::assertSame(0, $target['spend_minor']);
    }

    public function test_redemption_restoration_is_included_in_the_original_funded_basis(): void
    {
        $target = (new RefundEarningTarget)->remaining(100, ['paid_basis_minor' => 11000, 'qualifying_spend_minor' => 10000,
            'numerator' => 1, 'denominator' => 1], ['amount_minor' => 5000, 'restored_loyalty_minor' => 500]);
        self::assertSame(50, $target['points']);
    }

    public function test_legacy_awards_use_an_explicit_proportional_rule_without_inventing_a_rate(): void
    {
        $target = (new RefundEarningTarget)->remaining(100, [], ['original_line_total_minor' => 10000, 'amount_minor' => 3000]);
        self::assertSame(70, $target['points']);
        self::assertSame('legacy-proportional-purchase-line', $target['rule']);
    }
}
