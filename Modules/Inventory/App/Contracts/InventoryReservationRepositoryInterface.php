<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;
use Modules\Inventory\App\Enums\InventoryReleaseBlockReason;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryReservation;

interface InventoryReservationRepositoryInterface
{
    public function activeForUpdate(int $tenantId, int $variantId, Model $reference): ?InventoryReservation;

    public function createHold(InventoryBalance $balance, Model $reference, int $quantity, DateTimeInterface $expiresAt): InventoryReservation;

    public function referenceForRelease(int $id, ?int $tenantId): InventoryReservation;

    public function lockForTenant(int $tenantId, int $id): InventoryReservation;

    public function blockRelease(InventoryReservation $reservation, InventoryReleaseBlockReason $reason): void;

    public function setStatus(InventoryReservation $reservation, InventoryReservationStatus $status): void;

    public function compensationForOperation(InventoryReservation $reservation, string $operationKey): ?int;

    public function compensatedQuantity(InventoryReservation $reservation): int;

    public function recordCompensation(InventoryReservation $reservation, string $operationKey, int $quantity): void;

    public function expiredHolds(DateTimeInterface $until): LazyCollection;
}
