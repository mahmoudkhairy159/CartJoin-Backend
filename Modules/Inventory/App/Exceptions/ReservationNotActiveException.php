<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Exceptions;

use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryReservation;
use RuntimeException;

/**
 * Thrown when confirmReservation()/releaseReservation() is called against a
 * reservation whose status is no longer ACTIVE — and the transition is NOT a
 * safe idempotent revisit (i.e. the caller is asking for the opposite of what
 * already happened).
 *
 * This exists to kill the silent-no-op race in the reservation engine:
 *   - An expired-reservation sweep releases R between payment success and the
 *     order layer's confirmReservation(R) call.
 *   - Previously confirmReservation() saw status !== ACTIVE and bare-returned,
 *     so the caller believed the sale was fulfilled while on_hand was never
 *     decremented and no OUT movement was written — undetectable ledger drift.
 *
 * Now the caller MUST handle the race (re-reserve + re-confirm, or fail the
 * order explicitly) instead of silently treating a non-confirm as success.
 *
 * A genuinely idempotent revisit (e.g. confirm on an already-CONFIRMED row, or
 * release on an already-RELEASED row) is a safe no-op and does NOT throw — it
 * returns normally. Only the opposite-direction race throws.
 */
class ReservationNotActiveException extends RuntimeException
{
    public function __construct(public InventoryReservation $reservation, InventoryReservationStatus $attempted)
    {
        $actual = $reservation->status->value ?? 'unknown';
        parent::__construct(
            "Reservation {$reservation->id} cannot be {$attempted->label()}: current status is {$actual}."
        );
    }
}
