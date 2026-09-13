<?php

declare(strict_types=1);

namespace Modules\Product\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\ProductVariant;

class ProductFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('sku', "%$search%")
                ->orWhereLike('slug', "%$search%")
                ->orWhereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status): static
    {
        return $this->where('status', $status);
    }

    public function type($type): static
    {
        return $this->where('type', $type);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function vendorId($id): static
    {
        return $this->where('vendor_id', $id);
    }

    public function brandId($id): static
    {
        return $this->where('brand_id', $id);
    }

    public function categoryId($id): static
    {
        return $this->whereHas('categories', function ($q) use ($id) {
            $q->where('categories.id', $id);
        });
    }

    public function isFeatured($value): static
    {
        return $this->where('is_featured', (bool) $value);
    }

    /**
     * Storefront-only flag: only publishable products (REQ-017).
     */
    public function published($value = true): static
    {
        if (! $value) {
            return $this;
        }

        return $this->where('status', ProductStatus::ACTIVE->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereHas('variants', fn ($q) => $q->where('is_active', 1)->where('price', '>', 0));
    }

    /**
     * Price bounds consider purchasable variants only.
     *
     * ProductObserver::created() gives every SIMPLE product a placeholder
     * variant priced 0.00, so an unqualified `price <= X` matched *every*
     * product through that placeholder and `maxPrice` filtered nothing at
     * all. The same active-and-priced predicate `published()` uses is
     * applied here.
     */
    public function minPrice($amount): static
    {
        return $this->whereHas('variants', fn ($q) => $this->purchasable($q)->where('price', '>=', $amount));
    }

    public function maxPrice($amount): static
    {
        return $this->whereHas('variants', fn ($q) => $this->purchasable($q)->where('price', '<=', $amount));
    }

    private function purchasable($query)
    {
        return $query->where('is_active', 1)->where('price', '>', 0);
    }

    public function inStock($value = true): static
    {
        // Inventory module owns stock; until then treat any active variant as in-stock.
        return $this->whereHas('variants', fn ($q) => $q->where('is_active', 1));
    }

    /**
     * Storefront sort selector: price_asc|price_desc|newest|popular.
     */
    public function sort($sort): static
    {
        return match ($sort) {
            'price_asc' => $this->orderBy(
                ProductVariant::query()->select('price')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->where('is_active', 1)
                    ->orderBy('price', 'asc')
                    ->take(1),
                'asc'
            ),
            'price_desc' => $this->orderBy(
                ProductVariant::query()->select('price')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->where('is_active', 1)
                    ->orderBy('price', 'desc')
                    ->take(1),
                'desc'
            ),
            'popular' => $this->latest('updated_at'),
            'newest' => $this->latest('created_at'),
            default => $this,
        };
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }

    /**
     * Search module additive: matches sku, slug, name, description (translations).
     * Mirrors search() but adds translated description matching.
     */
    public function searchContent($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('sku', "%$search%")
                ->orWhereLike('slug', "%$search%")
                ->orWhereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereTranslationLike('description', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    /**
     * Search module additive: CASE-based relevance ordering.
     * Name/slug matches score higher than description-only matches.
     *
     * Locale-agnostic on purpose: searchContent() matches translations in
     * every locale, so scoring only the active locale would rank a foreign
     * -locale name match below a description match.
     */
    public function relevance($search): static
    {
        $term = '%'.strtolower((string) $search).'%';

        // selectRaw() appends to an empty column list, which would make the
        // query select ONLY this expression and hydrate column-less models.
        // Pin products.* first whenever nothing has been selected yet.
        if (is_null($this->query->getQuery()->columns)) {
            $this->query->select('products.*');
        }

        return $this->selectRaw('CASE
            WHEN LOWER(products.sku) LIKE ? THEN 4
            WHEN LOWER(products.slug) LIKE ? THEN 3
            WHEN EXISTS (
                SELECT 1 FROM product_translations pt
                WHERE pt.product_id = products.id
                AND (LOWER(pt.name) LIKE ? OR LOWER(pt.slug) LIKE ?)
            ) THEN 3
            WHEN EXISTS (
                SELECT 1 FROM product_translations pt
                WHERE pt.product_id = products.id
                AND LOWER(pt.description) LIKE ?
            ) THEN 1
            ELSE 0
        END as search_relevance', [
            $term,
            $term,
            $term,
            $term,
            $term,
        ])->orderByDesc('search_relevance');
    }
}
