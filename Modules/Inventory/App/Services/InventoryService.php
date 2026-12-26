<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\Inventory\App\Contracts\InventoryAdjustmentRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryBalanceRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryLocationRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryMovementRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryReservationRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Enums\InventoryReleaseBlockReason;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Inventory\App\Events\StockAdjusted;
use Modules\Inventory\App\Events\StockConfirmed;
use Modules\Inventory\App\Events\StockReleased;
use Modules\Inventory\App\Events\StockReserved;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Exceptions\ReservationNotActiveException;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Models\Order;

class InventoryService implements InventoryServiceInterface
{
    public function __construct(
        private readonly InventoryLocationRepositoryInterface $locations,
        private readonly InventoryBalanceRepositoryInterface $balances,
        private readonly InventoryReservationRepositoryInterface $reservations,
        private readonly InventoryMovementRepositoryInterface $movements,
        private readonly InventoryAdjustmentRepositoryInterface $adjustments,
        private readonly OrderFulfillmentRepositoryInterface $orders,
        private readonly PhysicalHandoffReadInterface $handoffs,
        private readonly ?FlashSaleAllocationInterface $flashAllocations = null,
    ) {}

    public function getDefaultLocation(int $tenantId, ?int $locationId = null): InventoryLocation
    {
        return $this->locations->forCheckout($tenantId, $locationId)
            ?? $this->locations->createDefaultWarehouse($tenantId);
    }

    public function getOrCreateBalance(int $variantId, int $locationId, int $tenantId): InventoryBalance
    {
        return $this->balances->getOrCreate($tenantId, $variantId, $locationId);
    }

    /**
     * Called on variant creation to ensure a balance row exists. Mirrors
     * the documented `initBalance(ProductVariant, ?int $locationId)` contract.
     */
    public function initBalance(Model $variant, ?int $locationId = null, ?int $tenantId = null): InventoryBalance
    {
        $tenantId ??= (int) $variant->tenant_id;
        $location = $this->getDefaultLocation($tenantId, $locationId);

        return $this->getOrCreateBalance((int) $variant->getKey(), $location->id, $tenantId);
    }

    public function getBalance(int $variantId, int $tenantId, ?int $locationId = null): ?InventoryBalance
    {
        return $this->balances->forVariant($tenantId, $variantId, $locationId);
    }

    public function getLowStockItems(int $tenantId): Collection
    {
        return $this->balances->lowStock($tenantId);
    }

    public function reserve(int $variantId, int $qty, Model $referenceable, int $tenantId, ?int $locationId = null): InventoryReservation
    {
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Reservation quantity must be positive.');
        }

        return DB::transaction(function () use ($variantId, $qty, $referenceable, $tenantId, $locationId) {
            $location = $referenceable instanceof Order && $referenceable->fulfillment_location_id !== null
                && ($locationId === null || $locationId === $referenceable->fulfillment_location_id)
                ? $this->locations->findForTenant($tenantId, $referenceable->fulfillment_location_id)
                : $this->getDefaultLocation($tenantId, $locationId);
            $balance = $this->getOrCreateBalance($variantId, $location->id, $tenantId);

            // A retry of an existing checkout must not count its active hold twice.
            $existing = $this->reservations->activeForUpdate($tenantId, $variantId, $referenceable);
            if ($existing !== null) {
                return $existing;
            }

            // Check availability and increase reserved in a single conditional update.
            if (! $this->balances->reserveAvailable($balance, $qty)) {
                throw new InsufficientStockException($variantId, $qty);
            }

            $reservation = $this->reservations->createHold(
                $balance, $referenceable, $qty, now()->addMinutes((int) config('inventory.reservation_ttl_minutes', 15)),
            );

            event(new StockReserved($reservation));
            $this->publishLowStockCrossing($this->balances->reload($balance), $qty, 'reservation:'.$reservation->id);

            return $reservation;
        });
    }

    public function releaseReservation(InventoryReservation|int $reservation): void
    {
        $this->release($reservation, expiredSweep: false);
    }

    private function release(InventoryReservation|int $reservation, bool $expiredSweep): void
    {
        DB::transaction(function () use ($reservation, $expiredSweep) {
            $id = $reservation instanceof InventoryReservation ? $reservation->id : $reservation;
            $reference = $this->reservations->referenceForRelease(
                $id, $reservation instanceof InventoryReservation ? (int) $reservation->tenant_id : null,
            );
            $ownerType = Relation::getMorphedModel($reference->referenceable_type) ?? $reference->referenceable_type;
            $orderReference = $ownerType === Order::class;
            if ($orderReference) {
                $this->orders->lockOrder((int) $reference->tenant_id, (int) $reference->referenceable_id);
            }
            $locked = $this->reservations->lockForTenant((int) $reference->tenant_id, $id);
            if ($locked->referenceable_type !== $reference->referenceable_type || $locked->referenceable_id !== $reference->referenceable_id) {
                throw new \DomainException('Reservation ownership changed during release.');
            }

            // Idempotent revisit: re-releasing an already-released row is a safe
            // no-op (e.g. a retried cancel callback or the expiry sweep catching
            // a row that a concurrent request already released). Do nothing.
            if ($locked->status->isReleased()) {
                return;
            }

            // A CONFIRMED reservation cannot be released — its stock was already
            // consumed by a fulfilled order. Releasing it would under-count
            // reserved and silently corrupt the ledger. Throw so the caller learns.
            if (! $locked->status->isActive()) {
                throw new ReservationNotActiveException($locked, InventoryReservationStatus::RELEASED);
            }

            // Flash checkout expiry decides under the same tenant and order
            // lock whether payment, COD acceptance, or proof still protects stock.
            if ($expiredSweep && $orderReference && $this->flashAllocations?->hasHeldAllocations(
                (int) $locked->tenant_id, [(int) $locked->referenceable_id],
            )) {
                return;
            }

            if ($orderReference && $this->handoffs->hasForOrder((int) $locked->tenant_id, (int) $locked->referenceable_id)) {
                $this->reservations->blockRelease($locked, InventoryReleaseBlockReason::PHYSICAL_OBLIGATION);

                return;
            }

            $this->balances->releaseHeld($locked);
            $this->reservations->setStatus($locked, InventoryReservationStatus::RELEASED);

            event(new StockReleased($locked));
        });
    }

    public function confirmReservation(InventoryReservation $reservation): void
    {
        DB::transaction(function () use ($reservation) {
            $locked = $this->reservations->lockForTenant((int) $reservation->tenant_id, $reservation->id);

            // Idempotent revisit: re-confirming an already-confirmed row is a
            // safe no-op (e.g. a retried payment-success callback). Do nothing.
            if ($locked->status->isConfirmed()) {
                return;
            }

            // Any other non-active status (RELEASED by expiry job, etc.) is the
            // dangerous race: the caller believes the sale is being fulfilled
            // but the reservation was already released. Throwing forces the
            // Order/Payment layer to handle it instead of silently treating a
            // non-confirm as success (which previously caused ledger drift).
            if (! $locked->status->isActive()) {
                throw new ReservationNotActiveException($locked, InventoryReservationStatus::CONFIRMED);
            }

            // Consume both counters together so the available quantity stays unchanged.
            if (! $this->balances->consumeHeld($locked)) {
                throw new InsufficientStockException((int) $locked->variant_id, (int) $locked->quantity);
            }

            $this->movements->record(
                $locked, InventoryMovementType::OUT, $locked->quantity, 'reservation_confirmed',
                InventoryReservation::class, $locked->id,
            );
            $this->reservations->setStatus($locked, InventoryReservationStatus::CONFIRMED);

            event(new StockConfirmed($locked));
        });
    }

    public function compensateConfirmedReservation(InventoryReservation $reservation, string $operationKey, ?int $quantity = null): int
    {
        if ($operationKey === '' || strlen($operationKey) > 100 || ($quantity !== null && $quantity <= 0)) {
            throw new \InvalidArgumentException('A stock compensation needs a stable operation key and a positive quantity.');
        }

        return DB::transaction(function () use ($reservation, $operationKey, $quantity): int {
            $locked = $this->reservations->lockForTenant((int) $reservation->tenant_id, $reservation->id);
            if (! $locked->status->isConfirmed()) {
                throw new ReservationNotActiveException($locked, InventoryReservationStatus::CONFIRMED);
            }

            $applied = $this->reservations->compensationForOperation($locked, $operationKey);
            if ($applied !== null) {
                return $applied;
            }

            $remaining = $locked->quantity - $this->reservations->compensatedQuantity($locked);
            $credit = min($remaining, $quantity ?? $remaining);
            if ($credit <= 0) {
                return 0;
            }

            if (! $this->balances->creditOnHand($locked, $credit)) {
                throw new \DomainException('The original inventory balance is unavailable for compensation.');
            }

            $this->reservations->recordCompensation($locked, $operationKey, $credit);
            $this->movements->record(
                $locked, InventoryMovementType::ADJUSTMENT_IN, $credit, 'reservation_compensated',
                InventoryReservation::class, $locked->id,
            );

            return $credit;
        });
    }

    /**
     * Credit physically returned goods at the supplied location and record a
     * RETURN movement. The return owner makes its restock command idempotent.
     */
    public function restock(
        int $variantId,
        int $qty,
        Model $referenceable,
        int $tenantId,
        ?int $locationId = null,
        ?string $reason = null,
    ): void {
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Restock quantity must be positive.');
        }

        DB::transaction(function () use ($variantId, $qty, $referenceable, $tenantId, $locationId, $reason) {
            $location = $this->getDefaultLocation($tenantId, $locationId);
            $balance = $this->getOrCreateBalance($variantId, $location->id, $tenantId);

            if (! $this->balances->creditOnHand($balance, $qty)) {
                throw new \DomainException('The return inventory balance is unavailable.');
            }

            $this->movements->record(
                $balance, InventoryMovementType::RETURN, $qty, $reason ?? 'return_restocked',
                $referenceable->getMorphClass(), $referenceable->getKey(),
            );
        });
    }

    public function applyAdjustment(InventoryAdjustment $adjustment): void
    {
        $applied = DB::transaction(function () use ($adjustment): ?InventoryAdjustment {
            $locked = $this->adjustments->lockWithItems((int) $adjustment->tenant_id, $adjustment->id);
            if ($locked->status->isApplied()) {
                return null;
            }

            $decreases = [];
            foreach ($locked->items as $item) {
                // Serialize the recount with concurrent holds and receipts before deriving its delta.
                $balance = $this->balances->getOrCreate(
                    $locked->tenant_id, $item->variant_id, $locked->location_id, lockForUpdate: true,
                );
                $before = (int) $balance->on_hand;
                $after = max(0, $before + (int) $item->quantity_change);
                $realDelta = $after - $before;

                $this->adjustments->recordQuantities($item, $before, $after);
                $this->balances->setLockedQuantity($balance, $after);

                if ($realDelta !== 0) {
                    $type = $realDelta > 0
                        ? InventoryMovementType::ADJUSTMENT_IN
                        : InventoryMovementType::ADJUSTMENT_OUT;
                    $this->movements->record(
                        $balance, $type, abs($realDelta), $locked->reason, InventoryAdjustment::class,
                        $locked->id, $locked->created_by_type, $locked->created_by_id,
                    );
                }

                if ($realDelta < 0) {
                    $decreases[$item->id] = [$balance, -$realDelta];
                }
            }

            $this->adjustments->markApplied($locked);
            foreach ($decreases as $itemId => [$balance, $decrease]) {
                $this->publishLowStockCrossing($balance, $decrease, 'adjustment:'.$locked->id.':'.$itemId);
            }

            return $locked;
        });

        if ($applied !== null) {
            event(new StockAdjusted($applied));
        }
    }

    /**
     * Move stock between two locations within the same tenant. Writes a
     * transfer_out movement at the source and a transfer_in movement at the
     * destination, atomically. Both locations must belong to the tenant.
     */
    public function transfer(int $variantId, int $fromLocationId, int $toLocationId, int $qty, int $tenantId): void
    {
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Transfer quantity must be positive.');
        }

        if ($fromLocationId === $toLocationId) {
            throw new \InvalidArgumentException('Source and destination locations must differ.');
        }

        DB::transaction(function () use ($variantId, $fromLocationId, $toLocationId, $qty, $tenantId) {
            $from = $this->locations->findForTenant($tenantId, $fromLocationId);
            $to = $this->locations->findForTenant($tenantId, $toLocationId);

            $source = $this->getOrCreateBalance($variantId, $from->id, $tenantId);
            if (! $this->balances->deductAvailable($source, $qty)) {
                throw new InsufficientStockException($variantId, $qty);
            }

            $destination = $this->getOrCreateBalance($variantId, $to->id, $tenantId);
            if (! $this->balances->creditOnHand($destination, $qty)) {
                throw new \DomainException('The destination inventory balance is unavailable.');
            }

            $movement = $this->movements->record($source, InventoryMovementType::TRANSFER_OUT, $qty, 'transfer_out');
            $this->movements->record($destination, InventoryMovementType::TRANSFER_IN, $qty, 'transfer_in');

            $this->publishLowStockCrossing($this->balances->reload($source), $qty, 'movement:'.$movement->id);
        });
    }

    private function publishLowStockCrossing(InventoryBalance $balance, int $decrease, string $operation): void
    {
        if ($decrease > 0 && $balance->isLowStock() && $balance->available + $decrease > $balance->low_stock_threshold) {
            event(new LowStockThresholdReached($balance, $operation, now()->toImmutable()));
        }
    }

    public function releaseExpiredReservations(): void
    {
        foreach ($this->reservations->expiredHolds(now()) as $reservation) {
            try {
                $this->release($reservation, expiredSweep: true);
            } catch (\Throwable $e) {
                report($e); // A single failed release must not prevent the remaining holds from expiring.
            }
        }
    }
}
