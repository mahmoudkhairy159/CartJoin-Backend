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

    public function releaseReservation(InventoryReservation|int $reservation): void;

    /**
     * Convert an active reservation into an `out` movement (order fulfilled).
     */
    public function confirmReservation(InventoryReservation $reservation): void;

    public function applyAdjustment(InventoryAdjustment $adjustment): void;

    /**
     * Move stock between two locations of the same tenant atomically.
     */
    public function transfer(int $variantId, int $fromLocationId, int $toLocationId, int $qty, int $tenantId): void;

    public function releaseExpiredReservations(): void;
}
