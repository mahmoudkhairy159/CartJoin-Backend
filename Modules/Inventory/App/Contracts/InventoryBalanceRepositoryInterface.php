<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryReservation;

interface InventoryBalanceRepositoryInterface
{
    public function listForAdmin(array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function listForTenant(int $tenantId, ?array $branchIds, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function findForTenant(int $tenantId, ?array $branchIds, int $variantId): InventoryBalance;

    public function getOrCreate(int $tenantId, int $variantId, int $locationId, bool $lockForUpdate = false): InventoryBalance;

    public function forVariant(int $tenantId, int $variantId, ?int $locationId): ?InventoryBalance;

    public function lowStock(int $tenantId): Collection;

    public function reload(InventoryBalance $balance): InventoryBalance;

    public function reserveAvailable(InventoryBalance $balance, int $quantity): bool;

    public function consumeHeld(InventoryReservation $reservation): bool;

    public function releaseHeld(InventoryReservation $reservation): void;

    public function creditOnHand(InventoryBalance|InventoryReservation $stock, int $quantity): bool;

    public function deductAvailable(InventoryBalance $balance, int $quantity): bool;

    public function setLockedQuantity(InventoryBalance $balance, int $onHand): void;
}
