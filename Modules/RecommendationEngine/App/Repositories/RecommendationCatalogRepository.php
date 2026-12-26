<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\RecommendationEngine\App\Contracts\RecommendationCatalogRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;

final class RecommendationCatalogRepository extends CustomBaseRepository implements RecommendationCatalogRepositoryInterface
{
    public function model(): string
    {
        return Product::class;
    }

    public function ownsProducts(int $tenantId, array $productIds): bool
    {
        return $this->model->newQuery()->where('products.tenant_id', $tenantId)->whereKey($productIds)->count() === count($productIds);
    }

    /** The catalog publication scope alone does not check the variant's own tenant in a central context. */
    private function published(int $tenantId): Builder
    {
        return Product::published()->where('products.tenant_id', $tenantId)
            ->whereHas('variants', fn ($variants) => $variants->where('product_variants.tenant_id', $tenantId)
                ->matchingShopOptions([]));
    }

    public function isPublicProduct(int $productId, int $tenantId): bool
    {
        return $this->published($tenantId)->whereKey($productId)->exists();
    }

    public function publishableIds(Collection $ids, int $tenantId): Collection
    {
        return $this->published($tenantId)->whereKey($ids->all())->pluck('products.id');
    }

    public function vendorApprovedIds(Collection $ids, int $tenantId): Collection
    {
        return DB::table('products as p')
            ->leftJoin('vendors as v', 'v.id', '=', 'p.vendor_id')
            ->leftJoin('tenant_vendors as tv', function ($join) use ($tenantId) {
                $join->on('tv.vendor_id', '=', 'v.id')
                    ->where('tv.tenant_id', '=', $tenantId);
            })
            ->where('p.tenant_id', $tenantId)
            ->whereIn('p.id', $ids)
            ->where(fn ($query) => $query->whereNull('p.vendor_id')->orWhere(
                fn ($vendor) => $vendor->where('v.is_active', 1)->where('tv.status', TenantVendorStatus::APPROVED->value),
            ))
            ->pluck('p.id')
            ->map(static fn ($id) => (int) $id);
    }

    public function stockedIds(Collection $ids, int $tenantId): Collection
    {
        return $this->model->newQuery()->where('products.tenant_id', $tenantId)->whereKey($ids->all())
            ->whereHas('variants', fn ($variants) => $variants->where('product_variants.tenant_id', $tenantId)
                ->matchingShopOptions(['inStock' => true]))
            ->pluck('products.id');
    }

    /** @return Collection<int, Product> Products keyed by ID with the current store's minimum active price. */
    public function cards(Collection $ids, int $tenantId, string $locale): Collection
    {
        $price = ProductVariant::query()->whereColumn('product_variants.product_id', 'products.id')
            ->where('product_variants.tenant_id', $tenantId)->matchingShopOptions([])->selectRaw('MIN(price)');

        return $this->model->newQuery()->where('products.tenant_id', $tenantId)->whereKey($ids->all())
            ->with(['translations' => fn ($query) => $query->where('locale', $locale)
                ->select('id', 'product_id', 'locale', 'name', 'slug')])
            ->select(['id', 'slug', 'image', 'image_variants'])->addSelect(['recommendation_price' => $price])
            ->withCasts(['recommendation_price' => 'decimal:2'])->get()->keyBy('id');
    }

    public function userPurchasedProductIds(int $userId, int $tenantId, int $historyDays): Collection
    {
        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.tenant_id', $tenantId)
            ->where('oi.tenant_id', $tenantId)
            ->where('o.user_id', $userId)
            ->where('o.payment_status', PaymentStatusCode::PAID->value)
            ->where('o.status', '!=', OrderStatusCode::CANCELLED->value)
            ->where('o.created_at', '>=', now()->subDays($historyDays))
            ->whereNotNull('oi.product_id')
            ->pluck('oi.product_id')
            ->unique()
            ->values();
    }

    public function categoryIds(int $tenantId, Collection $productIds): Collection
    {
        return DB::table('product_category as pc')
            ->join('products as p', 'p.id', '=', 'pc.product_id')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->where('c.tenant_id', $tenantId)
            ->where('p.tenant_id', $tenantId)
            ->whereIn('pc.product_id', $productIds)
            ->pluck('pc.category_id')
            ->unique()
            ->values();
    }

    public function ownsCategory(int $tenantId, int $categoryId): bool
    {
        return DB::table('categories')->where('tenant_id', $tenantId)->where('id', $categoryId)->exists();
    }

    public function personalizedScores(int $tenantId, Collection $categoryIds, Collection $purchasedProductIds, int $buffer): Collection
    {
        return $this->published($tenantId)
            ->join('product_category as pc', 'pc.product_id', '=', 'products.id')
            ->whereIn('pc.category_id', $categoryIds)
            ->whereNotIn('products.id', $purchasedProductIds)
            ->select('products.id')->selectRaw('COUNT(DISTINCT pc.category_id) AS score')
            ->groupBy('products.id')
            ->orderByDesc('score')->orderBy('products.id')
            ->limit($buffer)
            ->toBase()->get()->pluck('score', 'id');
    }
}
