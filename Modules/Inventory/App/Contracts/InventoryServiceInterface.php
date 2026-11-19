<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;

interface InventoryServiceInterface
{
    public function getDefaultLocation(int $tenantId, ?int $locationId = null): InventoryLocation;

    public function getOrCreateBalance(int $variantId, int $locationId, int $tenantId): InventoryBalance;

    /**
     * Ensure a balance row exists for a freshly-created variant.
     * Called from the Product module on variant creation.
     */
    public function initBalance(Model $variant, ?int $locationId = null, ?int $tenantId = null): InventoryBalance;

    public function getBalance(int $variantId, int $tenantId, ?int $locationId = null): ?InventoryBalance;

    /**
     * @return Collection<int, InventoryBalance>
     */
    public function getLowStockItems(int $tenantId): Collection;

    /**
     * Atomic reservation. Throws InsufficientStockException on oversell.
     */
    public function reserve(int $variantId, int $qty, Model $referenceable, int $tenantId, ?int $locationId = null): InventoryReservation;

    /**
     * Release an active reservation back to available stock.
     *
     * Idempotent on RELEASED (re-releasing an already-released row is a safe
     * no-op). Throws ReservationNotActiveException if the reservation is
     * CONFIRMED — its stock was already consumed by a fulfilled order and
     * cannot be released.
     */
    public function releaseReservation(InventoryReservation|int $reservation): void;

    /**
     * Convert an active reservation into an `out` movement (order fulfilled).
     *
     * Idempotent on CONFIRMED (re-confirming an already-confirmed row is a safe
     * no-op). Throws ReservationNotActiveException if the reservation is no
     * longer ACTIVE — e.g. the expiry job released it between payment success
     * and this call. The Order/Payment layer must handle the race rather than
     * silently treating a non-confirm as success.
     */
    public function confirmReservation(InventoryReservation $reservation): void;

    /**
     * Compensate a confirmed reservation at its original location. The order
     * owner must hold the order lock and establish that the units did not ship.
     * Replaying the operation returns the original quantity.
     */
    public function compensateConfirmedReservation(InventoryReservation $reservation, string $operationKey, ?int $quantity = null): int;

    /**
     * Put returned goods back on the shelf.
     *
     * Increments on_hand atomically and writes exactly one
     * InventoryMovementType::RETURN movement referencing $referenceable (a
     * ReturnItem, for OrderReturn's restock step). Distinct from
     * applyAdjustment(): an adjustment is a manual correction and writes
     * ADJUSTMENT_IN, which would mislabel every returned unit in reporting.
     *
     * Callers own idempotency — this method credits stock every time it is
     * invoked.
     */
    public function restock(
        int $variantId,
        int $qty,
        Model $referenceable,
        int $tenantId,
        ?int $locationId = null,
        ?string $reason = null,
    ): void;

    public function applyAdjustment(InventoryAdjustment $adjustment): void;

    /**
     * Move stock between two locations of the same tenant atomically.
     */
    public function transfer(int $variantId, int $fromLocationId, int $toLocationId, int $qty, int $tenantId): void;

    public function releaseExpiredReservations(): void;
}
