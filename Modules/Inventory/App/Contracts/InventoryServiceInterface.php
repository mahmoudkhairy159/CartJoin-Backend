<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryReservation;

interface InventoryServiceInterface
{
    public function getOrCreateBalance(int $variantId, int $locationId, int $tenantId): InventoryBalance;

    public function getDefaultLocation(int $tenantId): \Modules\Inventory\App\Models\InventoryLocation;

    public function reserve(int $variantId, int $qty, Model $referenceable, int $tenantId): InventoryReservation;

    public function releaseReservation(int $reservationId): void;

    public function confirmReservation(int $reservationId): void;

    public function applyAdjustment(InventoryAdjustment $adjustment): void;

    public function releaseExpiredReservations(): void;
}
