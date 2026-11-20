<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Unit;

use Modules\Core\App\Support\MoneyMath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * BE-1 — the shared half-up money rounding helper.
 *
 * bcmath truncates on every operation, and truncation understated tax and
 * stranded cents across the billing engine (14% of 9.99 was 1.39 instead of
 * 1.40). MoneyMath::roundHalfUp is the house rounding mode: ties round up,
 * and for negative values "up" means away from zero.
 */
final class MoneyMathTest extends TestCase
{
    public static function roundingCases(): array
    {
        return [
            // Positive values.
            'exact value is unchanged' => ['1.40', '1.40', 2],
            'fourteen percent of 9.99 rounds up' => ['1.3986', '1.40', 2],
            'half-cent boundary rounds up' => ['1.005', '1.01', 2],
            'half-cent boundary with trailing digits rounds up' => ['1.00500000001', '1.01', 2],
            'just below the half-cent boundary rounds down' => ['1.00499999', '1.00', 2],
            'quarter cent rounds down' => ['1.004', '1.00', 2],
            'zero stays zero' => ['0.00', '0.00', 2],

            // Negative values round away from zero on ties.
            'negative half-cent rounds away from zero' => ['-1.005', '-1.01', 2],
            'negative below half rounds toward zero' => ['-1.004', '-1.00', 2],
            'negative ordinary rounding' => ['-1.3986', '-1.40', 2],
            'negative signed zero collapses to zero' => ['-0.001', '0.00', 2],

            // Scale 4.
            'scale four keeps the fourth digit' => ['1.005', '1.0050', 4],
            'scale four rounds the fifth digit up' => ['0.00005', '0.0001', 4],
            'scale four truncation case from the refund ratio' => ['0.139998', '0.1400', 4],
            'scale four negative' => ['-0.00005', '-0.0001', 4],

            // Scale 0.
            'integer scale rounds up on five' => ['2.5', '3', 0],
            'integer scale negative rounds away from zero' => ['-2.5', '-3', 0],
        ];
    }

    #[DataProvider('roundingCases')]
    public function test_round_half_up_matches_the_house_mode(string $input, string $expected, int $scale): void
    {
        self::assertSame($expected, MoneyMath::roundHalfUp($input, $scale));
    }

    public function test_two_point_six_seven_five_is_not_corrupted_by_float_semantics(): void
    {
        // The classic binary-float trap: round(2.675, 2) is 2.67 in PHP
        // because 2.675 is really 2.67499999... bcmath stays exact.
        self::assertSame('2.68', MoneyMath::roundHalfUp('2.675', 2));
    }

    public function test_negative_scale_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MoneyMath::roundHalfUp('1.00', -1);
    }
}
