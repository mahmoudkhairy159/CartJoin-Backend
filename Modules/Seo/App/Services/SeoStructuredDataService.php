<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;

/**
 * schema.org JSON-LD builders (REQ-072-005).
 *
 * One invariant: a product's `offers.price` is the minimum active variant
 * price (decimal:2 string, bcmath-safe), never a fabricated or average
 * value. When a product has no salable variant, `offers` is omitted rather
 * than emitted with a zero/guessed price.
 */
class SeoStructuredDataService implements SeoStructuredDataServiceInterface
{
    public function forProductJsonLd(Product $product, array $availableByVariant = [], ?string $locale = null): array
    {
        $translation = $product->translate($locale ?? app()->getLocale(), true);
        $ld = [
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => (string) ($translation?->name ?: $product->slug),
            'sku' => (string) $product->sku,
        ];

        if ($translation?->description) {
            $ld['description'] = (string) $translation->description;
        }

        if ($product->image_url) {
            $ld['image'] = [$product->image_url];
        }

        $offers = $this->productOffers($product, $availableByVariant);
        if ($offers !== null) {
            $ld['offers'] = $offers;
        }

        return $ld;
    }

    public function forCategoryJsonLd(Category $category): array
    {
        return [
            '@context' => 'https://schema.org/',
            '@type' => 'CollectionPage',
            'name' => (string) ($category->name ?: $category->slug),
            'description' => $category->description ? (string) $category->description : null,
        ];
    }

    public function forBrandJsonLd(Brand $brand): array
    {
        $ld = [
            '@context' => 'https://schema.org/',
            '@type' => 'Brand',
            'name' => (string) ($brand->name ?: $brand->slug),
        ];

        if ($brand->description) {
            $ld['description'] = (string) $brand->description;
        }

        if ($brand->image_url) {
            $ld['logo'] = $brand->image_url;
        }

        return $ld;
    }

    public function forBreadcrumbJsonLd(array $breadcrumbs): array
    {
        $items = [];
        $position = 0;
        foreach ($breadcrumbs as $crumb) {
            $position++;
            $item = [
                '@type' => 'ListItem',
                'position' => $position,
                'name' => (string) ($crumb['name'] ?? ''),
            ];
            if (! empty($crumb['url'])) {
                $item['item'] = (string) $crumb['url'];
            }
            $items[] = $item;
        }

        return [
            '@context' => 'https://schema.org/',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * The minimum active, positively-priced variant as a schema.org Offer,
     * or null when the product has no salable variant.
     *
     * @return array<string, mixed>|null
     */
    protected function productOffers(Product $product, array $availableByVariant): ?array
    {
        $cheapest = $product->variants
            ->where('is_active', 1)
            ->filter(fn ($v) => bccomp((string) $v->price, '0', 2) > 0)
            ->sort(fn ($left, $right) => bccomp((string) $left->price, (string) $right->price, 2))
            ->first();

        if ($cheapest === null) {
            return null;
        }

        $offer = [
            '@type' => 'Offer',
            'price' => (string) $cheapest->price,
            'priceCurrency' => CatalogCurrency::resolve(0)->code,
        ];
        if (array_key_exists($cheapest->id, $availableByVariant)) {
            $offer['availability'] = $availableByVariant[$cheapest->id] > 0
                ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
        }

        return $offer;
    }
}
