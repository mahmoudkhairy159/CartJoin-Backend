<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Support;

/** Cumulative target, independent of callback order or the number of refund rails. */
final class RefundEarningTarget
{
    /** @return array{points:int,base_points:int,spend_minor:int,rule:string} */
    public function remaining(int $earned, array $snapshot, array $refund): array
    {
        $basis = max(0, (int) ($snapshot['paid_basis_minor'] ?? $refund['original_line_total_minor'] ?? 0));
        // A new award's basis is actual money/tenders paid; loyalty was already excluded.
        // Restoring that discount cannot reduce money-paid earning a second time.
        $returned = max(0, (int) ($refund['amount_minor'] ?? 0))
            + (($snapshot['paid_basis_excludes_loyalty'] ?? false) ? 0 : max(0, (int) ($refund['restored_loyalty_minor'] ?? 0)));
        $full = (bool) ($refund['fully_refunded'] ?? false)
            || ((int) ($refund['original_quantity'] ?? 0) > 0
                && (int) ($refund['refunded_quantity'] ?? 0) >= (int) $refund['original_quantity']);
        $retainedBasis = $full ? 0 : max(0, $basis - $returned);
        $spend = max(0, (int) ($snapshot['qualifying_spend_minor'] ?? 0));
        $remainingSpend = $basis > 0 ? (int) bcdiv(bcmul((string) $spend, (string) $retainedBasis, 0), (string) $basis, 0) : 0;
        if (isset($snapshot['paid_basis_minor'], $snapshot['numerator'], $snapshot['denominator'])) {
            $base = (int) bcdiv(bcmul(Money::fromMinor($remainingSpend), (string) $snapshot['numerator'], 8),
                (string) max(1, (int) $snapshot['denominator']), 0);
            $points = (int) bcdiv(bcmul((string) $base, (string) max(1, (int) ($snapshot['tier_multiplier_numerator'] ?? 1)), 0),
                (string) max(1, (int) ($snapshot['tier_multiplier_denominator'] ?? 1)), 0);

            return ['points' => min($earned, $points), 'base_points' => $base, 'spend_minor' => $remainingSpend,
                'rule' => 'snapshotted-rational-net-spend'];
        }
        // Historical awards retain their actual points; this is a declared proportional
        // compatibility rule, not a fabricated historical earn rate or payment snapshot.
        $points = $basis > 0 ? (int) bcdiv(bcmul((string) $earned, (string) $retainedBasis, 0), (string) $basis, 0) : 0;
        $base = (int) ($snapshot['base_points'] ?? $earned);
        $remainingBase = $basis > 0 ? (int) bcdiv(bcmul((string) $base, (string) $retainedBasis, 0), (string) $basis, 0) : 0;

        return ['points' => min($earned, $points), 'base_points' => $remainingBase, 'spend_minor' => $remainingSpend,
            'rule' => 'legacy-proportional-purchase-line'];
    }
}
