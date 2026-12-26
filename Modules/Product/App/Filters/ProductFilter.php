<?php

declare(strict_types=1);

namespace Modules\Product\App\Filters;

use App\Support\ListDateRange;
use App\Support\CatalogSearchText;
use EloquentFilter\ModelFilter;
use Illuminate\Database\Eloquent\Builder;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Product\App\Models\ProductVariant;

class ProductFilter extends ModelFilter
{
    /**
     * Upper bound on ids accepted by one multi-value filter (brandId, vendorId,
     * categoryId, attributeValueId) so a crafted querystring cannot build an
     * unbounded IN list.
     */
    public const MAX_FILTER_IDS = 100;

    /**
     * Normalise a multi-value id filter to a list of unique positive ints.
     *
     * Accepts a single id (int or numeric string), a PHP array (`brandId[]=1&brandId[]=2`)
     * or a comma list ("1,2"). Anything that is not a positive integer is dropped,
     * so an empty result means "no filter".
     *
     * @return list<int>
     */
    public static function idList(mixed $value): array
    {
        $items = match (true) {
            is_array($value) => $value,
            is_string($value) => explode(',', $value),
            default => [$value],
        };

        $ids = [];
        foreach ($items as $item) {
            if (! is_int($item) && ! is_string($item)) {
                continue;
            }
            $id = filter_var($item, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $ids[$id] = $id;
            }
        }

        return array_slice(array_values($ids), 0, self::MAX_FILTER_IDS);
    }

    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('sku', "%$search%")
                ->orWhereLike('slug', "%$search%")
                ->orWhereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereTranslationLike('description', "%$search%")
                ->orWhereTranslationLike('short_description', "%$search%")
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

    public function productIds(array $ids): static
    {
        return $this->whereIn('products.id', $ids);
    }

    /**
     * One id, an array or a comma list; several ids OR together (whereIn).
     */
    public function vendorId($id): static
    {
        $ids = self::idList($id);

        return $ids === [] ? $this : $this->whereIn('vendor_id', $ids);
    }

    /**
     * One id, an array or a comma list; several ids OR together (whereIn).
     */
    public function brandId($id): static
    {
        $ids = self::idList($id);

        return $ids === [] ? $this : $this->whereIn('brand_id', $ids);
    }

    /**
     * One id, an array or a comma list; several ids OR together.
     *
     * Exact category match by default (admin/tenant/vendor back-office lists).
     * Callers that also pass `categoryIncludeDescendants => true` (storefront
     * shop + catalog search, set server-side) match every descendant category
     * of each selected id as well.
     */
    public function categoryId($id): static
    {
        $ids = self::idList($id);
        if ($ids === []) {
            return $this;
        }

        if (filter_var($this->input('categoryIncludeDescendants', false), FILTER_VALIDATE_BOOLEAN)) {
            $ids = $this->withDescendantCategoryIds($ids);
        }

        return $this->whereHas('categories', function ($q) use ($ids) {
            $q->whereIn('categories.id', $ids);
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

        $this->query->published();

        return $this;
    }

    public function setup(): void
    {
        $options = array_intersect_key($this->input(), array_flip(['minPrice', 'maxPrice', 'attributeValueId', 'inStock']));
        if (array_key_exists('attributeValueId', $options) && self::idList($options['attributeValueId']) === []) {
            unset($options['attributeValueId']);
        }
        if (! filter_var($options['inStock'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            unset($options['inStock']);
        }
        if ($options !== []) {
            $this->query->whereHas('variants', fn ($variants) => $variants->matchingShopOptions($options));
        }
    }

    public function minRating($rating): static
    {
        return $this->whereExists(fn ($summary) => $summary->selectRaw('1')->from('product_rating_summaries')
            ->whereColumn('product_rating_summaries.tenant_id', 'products.tenant_id')
            ->whereColumn('product_rating_summaries.product_id', 'products.id')
            ->where('avg_rating', '>=', (int) $rating));
    }

    /**
     * Storefront sort selector: price_asc|price_desc|newest|popular.
     */
    public function sort($sort): static
    {
        if (in_array($sort, ['price_asc', 'price_desc'], true)) {
            $startingPrice = ProductVariant::query()->selectRaw('MIN(price)')
                ->whereColumn('product_variants.tenant_id', 'products.tenant_id')
                ->whereColumn('product_variants.product_id', 'products.id')
                ->where('is_active', 1)->where('price', '>', 0);

            return $this->orderBy($startingPrice, $sort === 'price_desc' ? 'desc' : 'asc');
        }

        return match ($sort) {
            'popular' => $this->orderByDesc($this->query->getConnection()->table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->selectRaw('COALESCE(SUM(order_items.quantity), 0)')
                ->whereColumn('order_items.tenant_id', 'products.tenant_id')
                ->whereColumn('orders.tenant_id', 'products.tenant_id')
                ->whereColumn('order_items.product_id', 'products.id')
                ->where('orders.payment_status', PaymentStatusCode::PAID->value)
                ->where('orders.status', '<>', OrderStatusCode::CANCELLED->value)
                ->where('orders.created_at', '>=', now()->subDays(30))),
            'newest' => $this->latest('created_at'),
            default => $this,
        };
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }

    /**
     * Search module additive: matches sku, slug, name, description (translations).
     * Mirrors search() but adds translated description matching.
     */
    public function searchContent($search): static
    {
        $search = trim((string) $search);
        $arabic = preg_match('/\p{Arabic}/u', $search) === 1;
        if ($this->indexedKeywords() && ! $arabic) {
            $matches = $this->query->getConnection()->table('product_translations')
                ->select('product_id')->whereFullText(['name', 'slug', 'description'], (string) $search);

            return $this->where(function ($query) use ($matches, $search): void {
                $query->whereIn('products.id', $matches)
                    ->orWhere('products.sku', $search)->orWhere('products.slug', $search);
            });
        }

        // An Arabic/English query can match its words across different translations.
        $search = $arabic ? CatalogSearchText::normalize($search) : $search;
        $words = $arabic ? preg_split('/\s+/u', trim($search), 6, PREG_SPLIT_NO_EMPTY) : [$search];
        if (! $words || $words === ['']) {
            return $this->whereRaw('1 = 0');
        }

        foreach ($words as $word) {
            $term = CatalogSearchText::containsPattern($word);
            $this->where(function (Builder $products) use ($term, $arabic): void {
                $products->whereRaw(CatalogSearchText::column('products.sku', $arabic)." LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw(CatalogSearchText::column('products.slug', $arabic)." LIKE ? ESCAPE '!'", [$term])
                    ->orWhereHas('translations', fn (Builder $translations) => $translations->where(function (Builder $fields) use ($term, $arabic): void {
                        foreach (['name', 'slug', 'description', 'short_description'] as $column) {
                            $fields->orWhereRaw(CatalogSearchText::column($column, $arabic)." LIKE ? ESCAPE '!'", [$term]);
                        }
                    }))
                    ->orWhereHas('tenant', fn (Builder $tenant) => $tenant->where(function (Builder $fields) use ($term, $arabic): void {
                        $fields->whereRaw(CatalogSearchText::column('code', $arabic)." LIKE ? ESCAPE '!'", [$term])
                            ->orWhereHas('translations', fn (Builder $translations) => $translations
                                ->whereRaw(CatalogSearchText::column('name', $arabic)." LIKE ? ESCAPE '!'", [$term]));
                    }));
            });
        }

        return $this;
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
        $search = trim((string) $search);
        $arabic = preg_match('/\p{Arabic}/u', $search) === 1;
        if ($this->indexedKeywords() && ! $arabic) {
            $rank = $this->query->getConnection()->table('product_translations')
                ->selectRaw('MATCH(name, slug, description) AGAINST (? IN NATURAL LANGUAGE MODE) AS score', [$search])
                ->whereColumn('product_id', 'products.id')->orderByDesc('score')->limit(1);

            return $this->orderByRaw('CASE WHEN sku = ? OR slug = ? THEN 0 ELSE 1 END', [$search, $search])
                ->orderByDesc($rank)->orderBy('products.id');
        }

        $term = CatalogSearchText::containsPattern($arabic ? CatalogSearchText::normalize($search) : $search);
        $sku = CatalogSearchText::column('products.sku', $arabic);
        $slug = CatalogSearchText::column('products.slug', $arabic);
        $name = CatalogSearchText::column('pt.name', $arabic);
        $translatedSlug = CatalogSearchText::column('pt.slug', $arabic);
        $description = CatalogSearchText::column('pt.description', $arabic);
        $shortDescription = CatalogSearchText::column('pt.short_description', $arabic);

        return $this->orderByRaw("CASE
            WHEN {$sku} LIKE ? ESCAPE '!' THEN 4
            WHEN {$slug} LIKE ? ESCAPE '!' THEN 3
            WHEN EXISTS (
                SELECT 1 FROM product_translations pt
                WHERE pt.product_id = products.id
                AND ({$name} LIKE ? ESCAPE '!' OR {$translatedSlug} LIKE ? ESCAPE '!')
            ) THEN 3
            WHEN EXISTS (
                SELECT 1 FROM product_translations pt
                WHERE pt.product_id = products.id
                AND ({$description} LIKE ? ESCAPE '!' OR {$shortDescription} LIKE ? ESCAPE '!')
            ) THEN 1
            ELSE 0
        END DESC", array_fill(0, 6, $term));
    }

    /**
     * Expand category ids to themselves plus every descendant (adjacency list,
     * arbitrary depth) in one recursive CTE. Children must share the parent's
     * tenant, and roots are pinned to the filtered tenant when one is set.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function withDescendantCategoryIds(array $ids): array
    {
        $bindings = $ids;
        $tenantClause = '';
        $tenantId = filter_var($this->input('tenantId'), FILTER_VALIDATE_INT);
        if ($tenantId !== false && $tenantId !== null) {
            $tenantClause = ' AND tenant_id = ?';
            $bindings[] = $tenantId;
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        $rows = $this->query->getConnection()->select(<<<SQL
            WITH RECURSIVE category_tree (id, tenant_id) AS (
                SELECT id, tenant_id FROM categories WHERE id IN ({$placeholders}){$tenantClause}
                UNION
                SELECT child.id, child.tenant_id FROM categories AS child
                JOIN category_tree ON child.parent_id = category_tree.id AND child.tenant_id = category_tree.tenant_id
            )
            SELECT id FROM category_tree
            SQL, $bindings);

        return array_map(static fn ($row): int => (int) $row->id, $rows);
    }

    private function indexedKeywords(): bool
    {
        return config('search.keyword_driver') === 'mysql_fulltext'
            && $this->query->getConnection()->getDriverName() === 'mysql';
    }
}
