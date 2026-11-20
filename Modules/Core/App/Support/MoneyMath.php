<?php

declare(strict_types=1);

namespace Modules\Core\App\Support;

/**
 * Shared bcmath money math.
 *
 * bcmath truncates to the requested scale on every operation — it never
 * rounds. Truncation is wrong for money that must match a statutory rate
 * (14% of 9.99 is 1.40, not 1.39) and it systematically under-computes tax.
 * This helper provides the house rounding mode: HALF UP, i.e. ties round
 * away from zero for negative values too (-1.005 at scale 2 → -1.01).
 *
 * Convention (mirrors Modules\Commission\App\Support\CommissionMath):
 *   - scale 2 for stored money,
 *   - scale 4 for intermediate ratios,
 *   - compute at a HIGHER intermediate scale, then round to the target
 *     scale here — bcmath already truncated the digits at the operation's
 *     own scale, so rounding a truncated value cannot recover them.
 *
 * NEVER use floats anywhere near these helpers.
 */
final class MoneyMath
{
    /**
     * Round half up (away from zero on ties) to $scale decimal places and
     * return a fixed-point string.
     *
     * The exact decimal arithmetic of bcmath avoids the binary-float trap:
     * roundHalfUp('2.675', 2) is 2.68, which number_format/round() on floats
     * famously get wrong.
     */
    public static function roundHalfUp(string $value, int $scale = 2): string
    {
        if ($scale < 0) {
            throw new \InvalidArgumentException('Scale must not be negative.');
        }

        $negative = bccomp($value, '0', 12) < 0;
        $abs = $negative ? bcsub('0', $value, 12) : $value;

        // Shift the absolute value up by $scale + 1 digits so the digit that
        // decides the rounding sits at the very end of the integer part.
        $shifted = bcmul($abs, bcpow('10', (string) ($scale + 1), 0), $scale + 1);
        $shiftedInt = bcmul($shifted, '1', 0);
        $roundingDigit = (int) substr($shiftedInt, -1);
        $keptInt = bcdiv($shiftedInt, '10', 0);

        if ($roundingDigit >= 5) {
            $keptInt = bcadd($keptInt, '1', 0);
        }

        $result = bcdiv($keptInt, bcpow('10', (string) $scale, 0), $scale);

        // Avoid a signed zero: -0.001 at scale 2 must come back as '0.00'.
        if ($negative && bccomp($result, '0', $scale) !== 0) {
            $result = '-'.$result;
        }

        return $result;
    }
}
