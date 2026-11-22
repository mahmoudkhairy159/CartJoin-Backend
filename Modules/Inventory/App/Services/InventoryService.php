<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryAdjustmentStatus;
use Modules\Inventory\App\Enums\InventoryLocationType;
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
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Enums\TenantBranchStatus;

class InventoryService implements InventoryServiceInterface
{
    /**
     * Resolve a location for the given tenant. Defaults to the active
     * tenant's primary location; auto-creates a "Default Warehouse" only
     * when none exists yet (idempotent, deterministic code per tenant).
     */
    public function getDefaultLocation(int $tenantId, ?int $locationId = null): InventoryLocation
    {
        $eligible = InventoryLocation::where('inventory_locations.tenant_id', $tenantId)
            ->where('inventory_locations.is_active', 1)
            ->where(fn ($query) => $query->whereNull('inventory_locations.tenant_branch_id')
                ->orWhereHas('branch', fn ($branch) => $branch->where('tenant_branches.tenant_id', $tenantId)
                    ->where('tenant_branches.status', TenantBranchStatus::ACTIVE->value)));
        if ($locationId !== null) {
            return $eligible->findOrFail($locationId);
        }

        $location = $eligible->leftJoin('tenant_branches as preferred_branch', function ($join): void {
            $join->on('preferred_branch.id', '=', 'inventory_locations.tenant_branch_id')
                ->on('preferred_branch.default_for_tenant_id', '=', 'inventory_locations.tenant_id');
        })->orderByRaw('CASE WHEN preferred_branch.id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('inventory_locations.id')
            ->select('inventory_locations.*')
            ->first();

        if (! $location) {
            try {
                $location = InventoryLocation::create([
                    'tenant_id' => $tenantId,
                    'code' => 'DEFAULT-'.$tenantId,
                    'type' => InventoryLocationType::WAREHOUSE,
                    'is_active' => true,
                ]);
                $location->translateOrNew('en')->name = 'Default Warehouse';
                $location->translateOrNew('ar')->name = 'المستودع الافتراضي';
                $location->save();
            } catch (QueryException $e) {
                // Concurrent request created the default location first; fetch it.
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $location = InventoryLocation::where('inventory_locations.tenant_id', $tenantId)
                    ->whereNull('tenant_branch_id')
                    ->where('is_active', 1)
                    ->where('code', 'DEFAULT-'.$tenantId)
                    ->firstOrFail();
            }
        }

        return $location;
    }

    public function getOrCreateBalance(int $variantId, int $locationId, int $tenantId): InventoryBalance
    {
        return InventoryBalance::firstOrCreate(
            ['tenant_id' => $tenantId, 'variant_id' => $variantId, 'location_id' => $locationId],
            ['on_hand' => 0, 'reserved' => 0],
        );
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
        $query = InventoryBalance::where('tenant_id', $tenantId)
            ->where('variant_id', $variantId);

        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }

        return $query->first();
    }

    public function getLowStockItems(int $tenantId): Collection
    {
        return InventoryBalance::where('tenant_id', $tenantId)
            ->whereNotNull('low_stock_threshold')
            ->whereRaw('(on_hand - reserved) <= low_stock_threshold')
            ->get();
    }

    /**
     * Atomic reservation using the documented single-statement conditional UPDATE.
     *
     *     UPDATE inventory_balances
     *     SET reserved = reserved + :qty
     *     WHERE tenant_id, variant_id, location_id
     *       AND (on_hand - reserved) >= :qty
     *
     * 0 rows affected → insufficient stock → throws → checkout aborts.
     * No application-level lock required; the row-level UPDATE is the lock.
     */
    public function reserve(int $variantId, int $qty, Model $referenceable, int $tenantId, ?int $locationId = null): InventoryReservation
    {
        return DB::transaction(function () use ($variantId, $qty, $referenceable, $tenantId, $locationId) {
            $location = $referenceable instanceof Order && $referenceable->fulfillment_location_id !== null
                && ($locationId === null || $locationId === $referenceable->fulfillment_location_id)
                ? InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)->findOrFail($referenceable->fulfillment_location_id)
                : $this->getDefaultLocation($tenantId, $locationId);
            $balance = $this->getOrCreateBalance($variantId, $location->id, $tenantId);

            // Idempotency: a retried checkout/webhook (or double-clicked "Place
            // Order") must not create a second ACTIVE reservation for the same
            // referenceable — that would double-count reserved stock. Return the
            // existing ACTIVE reservation under a row lock. The composite index
            // (referenceable_type, referenceable_id, status) keeps this cheap.
            $existing = InventoryReservation::where('referenceable_type', $referenceable->getMorphClass())
                ->where('tenant_id', $tenantId)
                ->where('referenceable_id', $referenceable->getKey())
                ->where('variant_id', $variantId)
                ->where('status', InventoryReservationStatus::ACTIVE)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $updated = DB::table('inventory_balances')
                ->where('id', $balance->id)
                ->where('tenant_id', $tenantId)
                ->where('variant_id', $variantId)
                ->where('location_id', $location->id)
                ->whereRaw('(on_hand - reserved) >= ?', [$qty])
                ->update([
                    'reserved' => DB::raw('reserved + '.(int) $qty),
                ]);

            if (! $updated) {
                throw new InsufficientStockException($variantId, $qty);
            }

            $reservation = InventoryReservation::create([
                'tenant_id' => $tenantId,
                'variant_id' => $variantId,
                'location_id' => $location->id,
                'referenceable_type' => $referenceable->getMorphClass(),
                'referenceable_id' => $referenceable->getKey(),
                'quantity' => $qty,
                'status' => InventoryReservationStatus::ACTIVE,
                'expires_at' => now()->addMinutes((int) config('inventory.reservation_ttl_minutes', 15)),
            ]);

            event(new StockReserved($reservation));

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
            $reference = InventoryReservation::findOrFail($id);
            $ownerType = Relation::getMorphedModel($reference->referenceable_type) ?? $reference->referenceable_type;
            $orderReference = $ownerType === Order::class;
            if ($orderReference) {
                app(OrderFulfillmentRepositoryInterface::class)
                    ->lockOrder((int) $reference->tenant_id, (int) $reference->referenceable_id);
            }
            $locked = InventoryReservation::where('tenant_id', $reference->tenant_id)->lockForUpdate()->findOrFail($id);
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
            if ($expiredSweep && $orderReference && app()->bound(FlashSaleAllocationInterface::class)
                && app(FlashSaleAllocationInterface::class)->hasHeldAllocations(
                    (int) $locked->tenant_id, [(int) $locked->referenceable_id],
                )) {
                return;
            }

            if ($orderReference && app(PhysicalHandoffReadInterface::class)
                ->hasForOrder((int) $locked->tenant_id, (int) $locked->referenceable_id)) {
                $locked->forceFill(['release_blocked_at' => $locked->release_blocked_at ?? now(),
                    'release_blocked_reason' => InventoryReleaseBlockReason::PHYSICAL_OBLIGATION])->save();

                return;
            }

            DB::table('inventory_balances')
                ->where('tenant_id', $locked->tenant_id)
                ->where('variant_id', $locked->variant_id)
                ->where('location_id', $locked->location_id)
                ->update([
                    'reserved' => DB::raw('GREATEST(reserved - '.(int) $locked->quantity.', 0)'),
                ]);

            $locked->update(['status' => InventoryReservationStatus::RELEASED]);

            event(new StockReleased($locked));
        });
    }

    public function confirmReservation(InventoryReservation $reservation): void
    {
        DB::transaction(function () use ($reservation) {
            $locked = InventoryReservation::lockForUpdate()->findOrFail($reservation->id);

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

            // Decrement on_hand AND reserved together. available (= on_hand - reserved)
            // stays invariant: on_hand drops by qty, reserved drops by qty.
            $quantity = (int) $locked->quantity;
            $updated = DB::table('inventory_balances')
                ->where('tenant_id', $locked->tenant_id)
                ->where('variant_id', $locked->variant_id)
                ->where('location_id', $locked->location_id)
                ->where('reserved', '>=', $quantity)
                ->where('on_hand', '>=', $quantity)
                ->update([
                    'on_hand' => DB::raw('on_hand - '.$quantity),
                    'reserved' => DB::raw('reserved - '.$quantity),
                ]);

            if ($updated !== 1) {
                throw new InsufficientStockException((int) $locked->variant_id, $quantity);
            }

            InventoryMovement::create([
                'tenant_id' => $locked->tenant_id,
                'variant_id' => $locked->variant_id,
                'location_id' => $locked->location_id,
                'type' => InventoryMovementType::OUT,
                // Signed ledger convention: OUT movements store a negative
                // quantity so SUM(quantity) reconciles against on_hand deltas.
                'quantity' => InventoryMovementType::OUT->sign($locked->quantity),
                'reason' => 'reservation_confirmed',
                'reference_type' => InventoryReservation::class,
                'reference_id' => $locked->id,
            ]);

            $locked->update(['status' => InventoryReservationStatus::CONFIRMED]);

            event(new StockConfirmed($locked));

            // A confirmed sale is the most common low-stock trigger — evaluate after commit.
            $balance = $this->getBalance($locked->variant_id, $locked->tenant_id, $locked->location_id);
            if ($balance && $balance->isLowStock()) {
                event(new LowStockThresholdReached($balance));
            }
        });
    }

    public function compensateConfirmedReservation(InventoryReservation $reservation, string $operationKey, ?int $quantity = null): int
    {
        if ($operationKey === '' || strlen($operationKey) > 100 || ($quantity !== null && $quantity <= 0)) {
            throw new \InvalidArgumentException('A stock compensation needs a stable operation key and a positive quantity.');
        }

        return DB::transaction(function () use ($reservation, $operationKey, $quantity): int {
            $locked = InventoryReservation::query()->where('tenant_id', $reservation->tenant_id)
                ->lockForUpdate()->findOrFail($reservation->id);
            if (! $locked->status->isConfirmed()) {
                throw new ReservationNotActiveException($locked, InventoryReservationStatus::CONFIRMED);
            }

            $compensations = DB::table('inventory_reservation_compensations')
                ->where('tenant_id', $locked->tenant_id)->where('reservation_id', $locked->id);
            $applied = (clone $compensations)->where('operation_key', $operationKey)->value('quantity');
            if ($applied !== null) {
                return (int) $applied;
            }

            $remaining = $locked->quantity - (int) $compensations->sum('quantity');
            $credit = min($remaining, $quantity ?? $remaining);
            if ($credit <= 0) {
                return 0;
            }

            $updated = DB::table('inventory_balances')
                ->where('tenant_id', $locked->tenant_id)
                ->where('variant_id', $locked->variant_id)
                ->where('location_id', $locked->location_id)
                ->increment('on_hand', $credit);
            if ($updated !== 1) {
                throw new \DomainException('The original inventory balance is unavailable for compensation.');
            }

            DB::table('inventory_reservation_compensations')->insert([
                'tenant_id' => $locked->tenant_id,
                'reservation_id' => $locked->id,
                'operation_key' => $operationKey,
                'quantity' => $credit,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            InventoryMovement::create([
                'tenant_id' => $locked->tenant_id,
                'variant_id' => $locked->variant_id,
                'location_id' => $locked->location_id,
                'type' => InventoryMovementType::ADJUSTMENT_IN,
                'quantity' => $credit,
                'reason' => 'reservation_compensated',
                'reference_type' => InventoryReservation::class,
                'reference_id' => $locked->id,
            ]);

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

            // Single-statement increment — same concurrency posture as
            // reserve()/confirmReservation(), no read-modify-write race.
            DB::table('inventory_balances')
                ->where('id', $balance->id)
                ->where('tenant_id', $tenantId)
                ->update([
                    'on_hand' => DB::raw('on_hand + '.(int) $qty),
                ]);

            InventoryMovement::create([
                'tenant_id' => $tenantId,
                'variant_id' => $variantId,
                'location_id' => $location->id,
                'type' => InventoryMovementType::RETURN,
                // Signed ledger convention: RETURN increases stock, so the
                // recorded quantity is positive.
                'quantity' => InventoryMovementType::RETURN->sign($qty),
                'reason' => $reason ?? 'return_restocked',
                'reference_type' => $referenceable->getMorphClass(),
                'reference_id' => $referenceable->getKey(),
            ]);
        });
    }

    public function applyAdjustment(InventoryAdjustment $adjustment): void
    {
        DB::transaction(function () use ($adjustment) {
            // Re-load with a pessimistic lock so concurrent adjustments on the
            // same items cannot race on quantity_before/after bookkeeping.
            $locked = InventoryAdjustment::lockForUpdate()->with(['items'])->findOrFail($adjustment->id);

            if ($locked->status->isApplied()) {
                return; // idempotent: never double-apply.
            }

            foreach ($locked->items as $item) {
                $balance = $this->getOrCreateBalance(
                    $item->variant_id,
                    $locked->location_id,
                    $locked->tenant_id,
                );

                $before = (int) $balance->on_hand;
                $change = (int) $item->quantity_change;
                // Clamp so quantity_after matches what GREATEST writes to the DB.
                $after = max(0, $before + $change);
                $realDelta = $after - $before; // actual on_hand change (may differ from $change when clamped)

                $item->update([
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                ]);

                DB::table('inventory_balances')
                    ->where('id', $balance->id)
                    ->where('tenant_id', $locked->tenant_id)
                    ->update([
                        'on_hand' => DB::raw('GREATEST(on_hand + '.$change.', 0)'),
                    ]);

                // Only write a movement when something actually changed.
                if ($realDelta !== 0) {
                    $type = $realDelta > 0
                        ? InventoryMovementType::ADJUSTMENT_IN
                        : InventoryMovementType::ADJUSTMENT_OUT;
                    InventoryMovement::create([
                        'tenant_id' => $locked->tenant_id,
                        'variant_id' => $item->variant_id,
                        'location_id' => $locked->location_id,
                        // Signed ledger convention (matches confirmReservation):
                        // sign() yields +realDelta for IN types, -realDelta for OUT.
                        'type' => $type,
                        'quantity' => $type->sign(abs($realDelta)),
                        'reason' => $locked->reason,
                        'reference_type' => InventoryAdjustment::class,
                        'reference_id' => $locked->id,
                        'created_by_id' => $locked->created_by_id,
                        'created_by_type' => $locked->created_by_type,
                    ]);
                }

                $balance->refresh();
                if ($balance->isLowStock()) {
                    event(new LowStockThresholdReached($balance));
                }
            }

            $locked->update(['status' => InventoryAdjustmentStatus::APPLIED]);
        });

        // Fired only after the transaction commits.
        event(new StockAdjusted($adjustment));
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
            $from = InventoryLocation::where('tenant_id', $tenantId)->findOrFail($fromLocationId);
            $to = InventoryLocation::where('tenant_id', $tenantId)->findOrFail($toLocationId);

            $source = $this->getOrCreateBalance($variantId, $from->id, $tenantId);

            // Atomically decrement source if it has enough available stock.
            $updated = DB::table('inventory_balances')
                ->where('id', $source->id)
                ->where('tenant_id', $tenantId)
                ->whereRaw('(on_hand - reserved) >= ?', [$qty])
                ->update([
                    'on_hand' => DB::raw('on_hand - '.$qty),
                ]);

            if (! $updated) {
                throw new InsufficientStockException($variantId, $qty);
            }

            $destination = $this->getOrCreateBalance($variantId, $to->id, $tenantId);

            DB::table('inventory_balances')
                ->where('id', $destination->id)
                ->where('tenant_id', $tenantId)
                ->update([
                    'on_hand' => DB::raw('on_hand + '.$qty),
                ]);

            InventoryMovement::create([
                'tenant_id' => $tenantId,
                'variant_id' => $variantId,
                'location_id' => $from->id,
                'type' => InventoryMovementType::TRANSFER_OUT,
                // Signed ledger convention: TRANSFER_OUT stores a negative qty.
                'quantity' => InventoryMovementType::TRANSFER_OUT->sign($qty),
                'reason' => 'transfer_out',
            ]);

            InventoryMovement::create([
                'tenant_id' => $tenantId,
                'variant_id' => $variantId,
                'location_id' => $to->id,
                'type' => InventoryMovementType::TRANSFER_IN,
                'quantity' => InventoryMovementType::TRANSFER_IN->sign($qty),
                'reason' => 'transfer_in',
            ]);
        });
    }

    public function releaseExpiredReservations(): void
    {
        // Chunked + bounded to stay safe on a table that grows with every checkout.
        InventoryReservation::where('status', InventoryReservationStatus::ACTIVE)
            ->where('expires_at', '<=', now())
            ->select(['id'])
            ->chunkById(200, function ($chunk) {
                foreach ($chunk as $reservation) {
                    try {
                        $this->release($reservation, expiredSweep: true);
                    } catch (\Throwable $e) {
                        report($e); // keep the sweep alive; per-row failures are logged.
                    }
                }
            });
    }
}
