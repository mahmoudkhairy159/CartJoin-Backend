<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Repositories\PriceListRepository;

class PriceListService extends BaseService implements PriceListServiceInterface
{
    public function __construct(
        private readonly PriceListRepository $priceListRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->priceListRepository;
    }

    /**
     * Create a price list. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user
     * (FlashSale/Brand pattern; constitution Principle I).
     */
    public function createOne(array $data): Model
    {
        if ($this->currentGuardIsAdmin()) {
            return parent::createOne($data);
        }

        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        return parent::createOne($data);
    }

    /**
     * Tenant identity must never change after creation for scoped guards
     * (anti-takeover). Admin is allowed to reassign.
     */
    public function updateOne(array $data, int $id): bool
    {
        if (! $this->currentGuardIsAdmin()) {
            unset($data['tenant_id']);
        }

        return parent::updateOne($data, $id);
    }

    /**
     * Bulk upsert price-list items against the `(price_list_id, variant_id)`
     * unique key. Existing rows update in place; new rows insert. Rows for
     * variants not present in `$items` are left untouched.
     *
     * @param  array<int, array{variant_id: int, price: numeric-string|float, min_quantity?: int}>  $items
     */
    public function syncItems(int $priceListId, array $items): void
    {
        $list = $this->findOrFailTenantOwned($priceListId);

        if (empty($items)) {
            return;
        }

        $requestedVariantIds = collect($items)
            ->pluck('variant_id')
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique();
        $ownedVariantIds = DB::table('product_variants')
            ->where('tenant_id', $list->tenant_id)
            ->whereIn('id', $requestedVariantIds)
            ->pluck('id')
            ->mapWithKeys(fn ($id): array => [(int) $id => true]);

        DB::transaction(function () use ($list, $items, $ownedVariantIds): void {
            $now = now();
            foreach ($items as $item) {
                $variantId = (int) ($item['variant_id'] ?? 0);
                if ($variantId <= 0 || ! $ownedVariantIds->has($variantId)) {
                    continue;
                }

                $price = (string) ($item['price'] ?? '0.00');
                $minQuantity = isset($item['min_quantity']) ? (int) $item['min_quantity'] : 1;

                DB::table('price_list_items')->upsert([
                    [
                        'price_list_id' => $list->id,
                        'variant_id' => $variantId,
                        'price' => $price,
                        'min_quantity' => $minQuantity,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ], ['price_list_id', 'variant_id'], ['price', 'min_quantity', 'updated_at']);
            }
        });
    }

    public function findWithVariantLabels(int $id, array $with = [], array $selected = [], array $withCount = []): PriceList
    {
        /** @var PriceList $list */
        $list = $this->findOneById($id, $with, $selected, $withCount);
        $this->priceListRepository->attachVariantLabels($list->items, (int) $list->tenant_id);

        return $list;
    }

    /**
     * Paginated list of a price list's items.
     */
    public function getItems(int $priceListId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $list = $this->findOrFailTenantOwned($priceListId);

        $page = $list->items()
            ->select('id', 'price_list_id', 'variant_id', 'price', 'min_quantity')
            ->paginate($perPage);
        $this->priceListRepository->attachVariantLabels($page->getCollection(), (int) $list->tenant_id);

        return $page;
    }

    /**
     * Delete a single item from a price list.
     */
    public function deleteItem(int $priceListId, int $itemId): bool
    {
        $list = $this->findOrFailTenantOwned($priceListId);

        return DB::table('price_list_items')
            ->where('price_list_id', $list->id)
            ->where('id', $itemId)
            ->delete() > 0;
    }

    /**
     * Resolve the list, enforcing tenant ownership for scoped guards.
     * Admin surface skips ownership (cross-tenant oversight).
     */
    protected function findOrFailTenantOwned(int $priceListId): PriceList
    {
        /** @var PriceList $list */
        $list = PriceList::query()->findOrFail($priceListId);

        if (! $this->currentGuardIsAdmin()) {
            $tenantId = $this->resolvedTenantId();
            if ($tenantId === null || (int) $list->tenant_id !== $tenantId) {
                // 404, never 403 — anti-enumeration (constitution Principle I).
                abort(404, __('basemodule::app.not-found'));
            }
        }

        return $list;
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
