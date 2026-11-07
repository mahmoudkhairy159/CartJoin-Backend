<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\PriceList\App\Models\PriceList;

/**
 * CRUD + bulk-item contract for tenant-scoped price lists (segment-specific
 * override sets). Mirrors the CRUD-service half of FlashSale's three-contract
 * split (the read-only resolver is PriceListResolverInterface).
 */
interface PriceListServiceInterface extends BaseServiceInterface
{
    public function findWithVariantLabels(int $id, array $with = [], array $selected = [], array $withCount = []): PriceList;

    /**
     * Bulk upsert price-list items against the `(price_list_id, variant_id)`
     * unique key. Existing rows update in place; new rows insert. Rows for
     * variants not present in `$items` are left untouched.
     *
     * @param  array<int, array{variant_id: int, price: numeric-string|float, min_quantity?: int}>  $items
     */
    public function syncItems(int $priceListId, array $items): void;

    /**
     * Paginated list of a price list's items.
     */
    public function getItems(int $priceListId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Delete a single item from a price list.
     */
    public function deleteItem(int $priceListId, int $itemId): bool;
}
