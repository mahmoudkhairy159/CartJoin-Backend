<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryBalanceRepositoryInterface;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Inventory\App\Repositories\Concerns\ScopesVendorInventory;

final class InventoryBalanceRepository extends CustomBaseRepository implements InventoryBalanceRepositoryInterface
{
    use ScopesVendorInventory;

    public function model(): string
    {
        return InventoryBalance::class;
    }

    public function listForAdmin(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return InventoryBalance::query()->filter($filters)
            ->with(['variant.product.translations', 'location.translations'])
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return InventoryBalance::query()->where('inventory_balances.tenant_id', $tenantId)
            ->whereIn('variant_id', $this->vendorVariants($tenantId, $vendorId)->select('product_variants.id'))
            ->filter($filters)
            ->with(['variant.translations', 'variant.product.translations', 'location.translations'])
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    public function listForTenant(int $tenantId, ?array $branchIds, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->tenantBalances($tenantId, $branchIds)->filter($filters)
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    public function findForTenant(int $tenantId, ?array $branchIds, int $variantId): InventoryBalance
    {
        return $this->tenantBalances($tenantId, $branchIds)->where('variant_id', $variantId)->firstOrFail();
    }

    private function tenantBalances(int $tenantId, ?array $branchIds): Builder
    {
        // An empty assignment list grants no branches. Only null means unrestricted.
        return InventoryBalance::query()->where('inventory_balances.tenant_id', $tenantId)
            ->when($branchIds !== null, fn ($query) => $query->whereHas('location', fn ($location) => $location
                ->where('inventory_locations.tenant_id', $tenantId)->whereIn('tenant_branch_id', $branchIds)))
            ->with(['variant.product.translations', 'location.translations']);
    }

    public function getOrCreate(int $tenantId, int $variantId, int $locationId, bool $lockForUpdate = false): InventoryBalance
    {
        $query = InventoryBalance::query();
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $this->requireStored($query->firstOrCreate(
            ['tenant_id' => $tenantId, 'variant_id' => $variantId, 'location_id' => $locationId],
            ['on_hand' => 0, 'reserved' => 0],
        ));
    }

    public function forVariant(int $tenantId, int $variantId, ?int $locationId): ?InventoryBalance
    {
        $query = InventoryBalance::query()->where('tenant_id', $tenantId)->where('variant_id', $variantId);

        return $locationId === null
            ? $query->atCheckoutLocation()->first()
            : $query->where('location_id', $locationId)->first();
    }

    /** @return Collection<int, InventoryBalance> */
    public function lowStock(int $tenantId): Collection
    {
        return InventoryBalance::query()->where('tenant_id', $tenantId)
            ->whereNotNull('low_stock_threshold')
            ->whereRaw('(on_hand - reserved) <= low_stock_threshold')
            ->get();
    }

    public function reload(InventoryBalance $balance): InventoryBalance
    {
        return InventoryBalance::query()->where('tenant_id', $balance->tenant_id)->findOrFail($balance->id);
    }

    private function stock(InventoryBalance|InventoryReservation $stock): QueryBuilder
    {
        $query = DB::table('inventory_balances')
            ->where('tenant_id', $stock->tenant_id)
            ->where('variant_id', $stock->variant_id)
            ->where('location_id', $stock->location_id);

        return $stock instanceof InventoryBalance ? $query->where('id', $stock->id) : $query;
    }

    public function reserveAvailable(InventoryBalance $balance, int $quantity): bool
    {
        return $this->stock($balance)->whereRaw('(on_hand - reserved) >= ?', [$quantity])
            ->increment('reserved', $quantity) === 1;
    }

    public function consumeHeld(InventoryReservation $reservation): bool
    {
        $quantity = (int) $reservation->quantity;

        return $this->stock($reservation)
            ->where('reserved', '>=', $quantity)->where('on_hand', '>=', $quantity)
            ->update([
                'on_hand' => DB::raw('on_hand - '.$quantity),
                'reserved' => DB::raw('reserved - '.$quantity),
            ]) === 1;
    }

    public function releaseHeld(InventoryReservation $reservation): void
    {
        $this->stock($reservation)->update([
            'reserved' => DB::raw('GREATEST(reserved - '.(int) $reservation->quantity.', 0)'),
        ]);
    }

    public function creditOnHand(InventoryBalance|InventoryReservation $stock, int $quantity): bool
    {
        return $this->stock($stock)->increment('on_hand', $quantity) === 1;
    }

    public function deductAvailable(InventoryBalance $balance, int $quantity): bool
    {
        return $this->stock($balance)->whereRaw('(on_hand - reserved) >= ?', [$quantity])
            ->decrement('on_hand', $quantity) === 1;
    }

    public function setLockedQuantity(InventoryBalance $balance, int $onHand): void
    {
        if ($balance->on_hand === $onHand) {
            return;
        }
        if ($this->stock($balance)->update(['on_hand' => $onHand]) !== 1) {
            throw new \RuntimeException('The locked inventory balance could not be updated.');
        }

        // The row remains locked, so threshold checks can use this exact snapshot.
        $balance->on_hand = $onHand;
        $balance->syncOriginalAttribute('on_hand');
    }
}
