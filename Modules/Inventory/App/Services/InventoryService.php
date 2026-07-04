<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryAdjustmentStatus;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Inventory\App\Events\StockAdjusted;
use Modules\Inventory\App\Events\StockConfirmed;
use Modules\Inventory\App\Events\StockReleased;
use Modules\Inventory\App\Events\StockReserved;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Inventory\App\Models\InventoryReservation;

class InventoryService implements InventoryServiceInterface
{
    public function getOrCreateBalance(int $variantId, int $locationId, int $tenantId): InventoryBalance
    {
        return InventoryBalance::firstOrCreate(
            ['tenant_id' => $tenantId, 'variant_id' => $variantId, 'location_id' => $locationId],
            ['on_hand' => 0, 'reserved' => 0, 'available' => 0],
        );
    }

    public function getDefaultLocation(int $tenantId): InventoryLocation
    {
        $location = InventoryLocation::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if (! $location) {
            $location = InventoryLocation::create([
                'tenant_id'  => $tenantId,
                'code'       => 'DEFAULT-' . $tenantId,
                'type'       => InventoryLocationType::WAREHOUSE,
                'is_active'  => true,
            ]);
            $location->translateOrNew('en')->name = 'Default Warehouse';
            $location->translateOrNew('ar')->name = 'المستودع الافتراضي';
            $location->save();
        }

        return $location;
    }

    public function reserve(int $variantId, int $qty, Model $referenceable, int $tenantId): InventoryReservation
    {
        return DB::transaction(function () use ($variantId, $qty, $referenceable, $tenantId) {
            $location = $this->getDefaultLocation($tenantId);

            $this->getOrCreateBalance($variantId, $location->id, $tenantId);

            $updated = DB::table('inventory_balances')
                ->where('tenant_id', $tenantId)
                ->where('variant_id', $variantId)
                ->where('location_id', $location->id)
                ->where('available', '>=', $qty)
                ->update([
                    'reserved'  => DB::raw('reserved + ' . $qty),
                    'available' => DB::raw('available - ' . $qty),
                ]);

            if (! $updated) {
                throw new InsufficientStockException($variantId, $qty);
            }

            $reservation = InventoryReservation::create([
                'tenant_id'          => $tenantId,
                'variant_id'         => $variantId,
                'location_id'        => $location->id,
                'referenceable_type' => $referenceable->getMorphClass(),
                'referenceable_id'   => $referenceable->getKey(),
                'quantity'           => $qty,
                'status'             => InventoryReservationStatus::ACTIVE,
                'expires_at'         => now()->addMinutes(config('inventory.reservation_ttl_minutes', 15)),
            ]);

            event(new StockReserved($reservation));

            return $reservation;
        });
    }

    public function releaseReservation(int $reservationId): void
    {
        DB::transaction(function () use ($reservationId) {
            $reservation = InventoryReservation::lockForUpdate()->findOrFail($reservationId);

            if (! $reservation->status->isActive()) {
                return;
            }

            DB::table('inventory_balances')
                ->where('tenant_id', $reservation->tenant_id)
                ->where('variant_id', $reservation->variant_id)
                ->where('location_id', $reservation->location_id)
                ->update([
                    'reserved'  => DB::raw('reserved - ' . $reservation->quantity),
                    'available' => DB::raw('available + ' . $reservation->quantity),
                ]);

            $reservation->update(['status' => InventoryReservationStatus::RELEASED]);

            event(new StockReleased($reservation));
        });
    }

    public function confirmReservation(int $reservationId): void
    {
        DB::transaction(function () use ($reservationId) {
            $reservation = InventoryReservation::lockForUpdate()->findOrFail($reservationId);

            if (! $reservation->status->isActive()) {
                return;
            }

            DB::table('inventory_balances')
                ->where('tenant_id', $reservation->tenant_id)
                ->where('variant_id', $reservation->variant_id)
                ->where('location_id', $reservation->location_id)
                ->update([
                    'on_hand'  => DB::raw('on_hand - ' . $reservation->quantity),
                    'reserved' => DB::raw('reserved - ' . $reservation->quantity),
                ]);

            InventoryMovement::create([
                'tenant_id'      => $reservation->tenant_id,
                'variant_id'     => $reservation->variant_id,
                'location_id'    => $reservation->location_id,
                'type'           => InventoryMovementType::OUT,
                'quantity'       => $reservation->quantity,
                'reason'         => 'reservation_confirmed',
                'reference_type' => InventoryReservation::class,
                'reference_id'   => $reservation->id,
            ]);

            $reservation->update(['status' => InventoryReservationStatus::CONFIRMED]);

            event(new StockConfirmed($reservation));
        });
    }

    public function applyAdjustment(InventoryAdjustment $adjustment): void
    {
        DB::transaction(function () use ($adjustment) {
            $adjustment->load('items');

            foreach ($adjustment->items as $item) {
                $balance = $this->getOrCreateBalance($item->variant_id, $adjustment->location_id, $adjustment->tenant_id);

                $quantityBefore = $balance->on_hand;
                $quantityAfter  = $quantityBefore + $item->quantity_change;

                $item->update([
                    'quantity_before' => $quantityBefore,
                    'quantity_after'  => $quantityAfter,
                ]);

                DB::table('inventory_balances')
                    ->where('id', $balance->id)
                    ->update([
                        'on_hand'   => DB::raw('on_hand + ' . $item->quantity_change),
                        'available' => DB::raw('available + ' . $item->quantity_change),
                    ]);

                InventoryMovement::create([
                    'tenant_id'       => $adjustment->tenant_id,
                    'variant_id'      => $item->variant_id,
                    'location_id'     => $adjustment->location_id,
                    'type'            => InventoryMovementType::ADJUSTMENT,
                    'quantity'        => $item->quantity_change,
                    'reason'          => $adjustment->reason,
                    'reference_type'  => InventoryAdjustment::class,
                    'reference_id'    => $adjustment->id,
                    'created_by_id'   => $adjustment->created_by_id,
                    'created_by_type' => $adjustment->created_by_type,
                ]);

                $balance->refresh();
                if ($balance->low_stock_threshold !== null && $balance->available <= $balance->low_stock_threshold) {
                    event(new LowStockThresholdReached($balance));
                }
            }

            $adjustment->update(['status' => InventoryAdjustmentStatus::APPLIED]);
        });

        event(new StockAdjusted($adjustment));
    }

    public function releaseExpiredReservations(): void
    {
        $expired = InventoryReservation::where('status', InventoryReservationStatus::ACTIVE)
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expired as $reservation) {
            $this->releaseReservation($reservation->id);
        }
    }
}
