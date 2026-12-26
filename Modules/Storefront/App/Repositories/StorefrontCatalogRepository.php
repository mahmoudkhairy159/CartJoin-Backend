<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Product\App\Models\AttributeValue;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Product\App\Support\StorefrontProductProjection;
use Modules\Storefront\App\Contracts\StorefrontCatalogRepositoryInterface;

final class StorefrontCatalogRepository implements StorefrontCatalogRepositoryInterface
{
    /** @return array{?ProductVariant, Collection, Collection, object} */
    public function facetData(int $tenantId, array $filters): array
    {
        $products = Product::query()->where('tenant_id', $tenantId)->published()->filter($filters)->select('products.id');
        $variants = ProductVariant::query()->where('tenant_id', $tenantId)
            ->whereIn('product_id', $products)->matchingShopOptions($filters);
        $range = (clone $variants)->selectRaw('MIN(price) AS min_price, MAX(price) AS max_price')->first();
        $counts = (clone $variants)->join('product_variant_attributes AS pva', 'pva.variant_id', '=', 'product_variants.id')
            ->groupBy('pva.attribute_value_id')->selectRaw('pva.attribute_value_id, COUNT(DISTINCT product_variants.product_id) AS count')
            ->pluck('count', 'attribute_value_id');
        $attributes = AttributeValue::with(['translations', 'attribute.translations'])
            ->whereHas('attribute', fn (Builder $query) => $query->where('attributes.tenant_id', $tenantId))->whereIn('id', $counts->keys())->orderBy('attribute_id')->orderBy('sort_order')->get();
        $ratingQuery = DB::table('product_rating_summaries')
            ->where('tenant_id', $tenantId)->whereIn('product_id', $products);
        $ratings = $ratingQuery->selectRaw(implode(', ', array_map(
            fn ($n) => "COUNT(CASE WHEN avg_rating >= {$n} THEN 1 END) AS rating_{$n}", range(1, 5)
        )))->first();

        return [$range, $counts, $attributes, $ratings];
    }

    public function hasPublishedProduct(string $slug, int $tenantId): bool
    {
        return $this->publishedProduct($slug, $tenantId)->exists();
    }

    private function publishedProduct(string $slug, int $tenantId): Builder
    {
        return Product::query()->where('tenant_id', $tenantId)
            ->where(function (Builder $query) use ($slug): void {
                // Seeded products may have only a translated slug.
                $query->where('slug', $slug)
                    ->orWhereHas('translations', fn ($t) => $t->where('slug', $slug));
            })
            ->published();
    }

    public function detail(int $tenantId, string $slug): ?Product
    {
        return $this->publishedProduct($slug, $tenantId)
            ->select([...StorefrontProductProjection::CARD_COLUMNS, 'products.tenant_id'])
            ->with([
                'translations:id,product_id,locale,name,slug,description,short_description,meta_title,meta_description',
                'images:id,product_id,path,image_variants,alt_text,sort_order,is_primary',
                'variants' => fn ($variants) => $variants->where('product_variants.tenant_id', $tenantId)
                    ->select(['id', 'product_id', 'sku', 'price', 'compare_at_price', 'is_active']),
                'variants.attributeValues' => fn ($values) => $values
                    ->whereHas('attribute', fn (Builder $query) => $query->where('attributes.tenant_id', $tenantId))
                    ->select('attribute_values.id', 'attribute_values.color_hex'),
                'variants.attributeValues.translations:id,attribute_value_id,locale,label,value',
            ])
            ->orderByRaw('CASE WHEN products.slug = ? THEN 0 ELSE 1 END', [$slug])
            ->orderBy('products.id')
            ->first();
    }

    public function checkoutBalances(int $tenantId, array $variantIds): Collection
    {
        return InventoryBalance::query()->atCheckoutLocation()
            ->where('tenant_id', $tenantId)->whereIn('variant_id', $variantIds)
            ->get(['variant_id', 'on_hand', 'reserved'])->keyBy('variant_id');
    }
}
