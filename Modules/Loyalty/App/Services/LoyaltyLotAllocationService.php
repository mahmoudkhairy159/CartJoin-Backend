<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReservationRepositoryInterface;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;

/**
 * Deterministic FIFO lot selection, allocation, and restoration.
 * All lot mutations happen inside the caller's transaction with lots locked.
 */
final class LoyaltyLotAllocationService
{
    public function __construct(
        private readonly LoyaltyReservationRepositoryInterface $reservations,

        private LoyaltyLedgerRepositoryInterface $ledger,
    ) {}

    /**
     * Reserve points from FIFO lots, creating allocation rows and bumping lot
     * reserved_points. Returns the list of (lot, points) allocations.
     *
     * @return array<int, array{lot: LoyaltyPointLot, points: int}>
     */
    public function reserveFromLots(int $tenantId, int $accountId, int $points): array
    {
        $allocations = [];
        $remaining = $points;

        foreach ($this->ledger->fifoAvailableLots($tenantId, $accountId, lock: true) as $lot) {
            if ($remaining <= 0) {
                break;
            }
            $available = $lot->remaining_points - $lot->reserved_points;
            if ($available <= 0) {
                continue;
            }
            $take = min($available, $remaining);
            $this->ledger->reserveLot($lot, $take);
            $allocations[] = ['lot' => $lot, 'points' => $take];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            // Not enough available lots — caller should have validated.
            throw new \RuntimeException('Insufficient available lots to reserve.');
        }

        return $allocations;
    }

    /**
     * Debit unreserved lot balance for a ledger debit that is not backed by a
     * reservation (earn reversal / clawback). Lots created by the reversed
     * earning transactions are drained first so the reversal unwinds the exact
     * points it is compensating; any shortfall falls through to FIFO order.
     *
     * Without this, `sum(lots.remaining)` drifts permanently above
     * `points_balance` after a clawback and the orphaned lots later expire,
     * pushing the account below its configured negative floor.
     *
     * @param  array<int, int>  $preferredSourceTransactionIds
     * @return int points actually debited (may be less than requested when the
     *             account's unreserved lot balance is short)
     */
    public function debitLots(
        int $tenantId,
        int $accountId,
        int $points,
        array $preferredSourceTransactionIds = [],
    ): int {
        $remaining = max(0, $points);
        if ($remaining === 0) {
            return 0;
        }

        $lots = $this->ledger->fifoAvailableLots($tenantId, $accountId, lock: true, includeExpired: true);
        if ($preferredSourceTransactionIds !== []) {
            $lots = $lots->sortBy(
                fn (LoyaltyPointLot $lot): int => in_array(
                    (int) $lot->source_transaction_id,
                    $preferredSourceTransactionIds,
                    true,
                ) ? 0 : 1
            )->values();
        }

        foreach ($lots as $lot) {
            if ($remaining <= 0) {
                break;
            }
            $available = (int) $lot->remaining_points - (int) $lot->reserved_points;
            if ($available <= 0) {
                continue;
            }
            $take = min($available, $remaining);
            $this->ledger->reverseLot($lot, $take);
            $remaining -= $take;
        }

        return $points - $remaining;
    }

    /** Settle only fully backed holds inside the caller's account and reservation locks. */
    public function settleAllocations(LoyaltyRedemptionReservation $reservation, bool $consume): void
    {
        $allocations = $this->reservations->allocationQueryForTenant((int) $reservation->tenant_id)
            ->where('reservation_id', $reservation->id)->orderBy('point_lot_id')->lockForUpdate()->get();
        if ($allocations->isEmpty() || (int) $allocations->sum('points') !== (int) $reservation->reserved_points) {
            throw LoyaltyStateConflictException::for('reservation_not_active');
        }
        foreach ($allocations as $allocation) {
            if ((int) $allocation->points <= 0) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }
            $this->ledger->settleLot($reservation, (int) $allocation->point_lot_id, (int) $allocation->points, $consume);
        }
    }
}
