<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyReservationAllocation;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;

/**
 * Deterministic FIFO lot selection, allocation, and restoration.
 * All lot mutations happen inside the caller's transaction with lots locked.
 */
final class LoyaltyLotAllocationService
{
    public function __construct(
        private LoyaltyLedgerRepository $ledger,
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
            LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($lot->id)
                ->update([
                    'reserved_points' => DB::raw('reserved_points + '.$take),
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);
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
            LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($lot->id)
                ->update([
                    'remaining_points' => DB::raw('remaining_points - '.$take),
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);
            LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($lot->id)
                ->where('remaining_points', '<=', 0)
                ->update(['status' => LoyaltyLotStatus::REVERSED->value]);
            $remaining -= $take;
        }

        return $points - $remaining;
    }

    /**
     * Restore reserved points back to lots (on reservation release/expire).
     */
    public function restoreAllocations(int $tenantId, int $reservationId): void
    {
        $allocations = LoyaltyReservationAllocation::query()
            ->where('tenant_id', $tenantId)
            ->where('reservation_id', $reservationId)
            ->get();

        foreach ($allocations as $allocation) {
            LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($allocation->point_lot_id)
                ->update([
                    'reserved_points' => DB::raw('GREATEST(reserved_points - '.(int) $allocation->points.', 0)'),
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);
        }
    }

    /**
     * Consume reserved points on order confirmation: move the reserved portion
     * into consumed/reversed by reducing remaining_points and clearing the
     * reserved portion.
     */
    public function consumeAllocations(int $tenantId, int $reservationId): void
    {
        $allocations = LoyaltyReservationAllocation::query()
            ->where('tenant_id', $tenantId)
            ->where('reservation_id', $reservationId)
            ->get();

        foreach ($allocations as $allocation) {
            $points = (int) $allocation->points;
            $updated = LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($allocation->point_lot_id)
                ->where('remaining_points', '>=', $points)
                ->where('reserved_points', '>=', $points)
                ->update([
                    'remaining_points' => DB::raw('remaining_points - '.$points),
                    'reserved_points' => DB::raw('reserved_points - '.$points),
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);
            if ($updated !== 1) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }

            // If the lot is now fully consumed, flip status. This compares the
            // column to the literal 0 — `whereColumn` would quote 0 as a column
            // identifier (SQL error on MySQL, always-false on SQLite).
            LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($allocation->point_lot_id)
                ->where('remaining_points', '<=', 0)
                ->update(['status' => LoyaltyLotStatus::CONSUMED->value]);
        }
    }
}
