<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;
use Modules\Tenant\App\Models\TenantSetting;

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
    public function forProductJsonLd(Product $product): array
    {
        $ld = [
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => (string) ($product->name ?: $product->slug),
            'sku' => (string) $product->sku,
        ];

        if ($product->description) {
            $ld['description'] = (string) $product->description;
        }

        if ($product->image_url) {
            $ld['image'] = [$product->image_url];
        }

        $offers = $this->productOffers($product);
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
    protected function productOffers(Product $product): ?array
    {
        $cheapest = $product->variants
            ->where('is_active', 1)
            ->filter(fn ($v) => (float) (string) $v->price > 0)
            ->sortBy(fn ($v) => (float) (string) $v->price)
            ->first();

        if ($cheapest === null) {
            return null;
        }

        return [
            '@type' => 'Offer',
            'price' => (string) $cheapest->price,
            'priceCurrency' => $this->tenantCurrencyCode((int) $product->tenant_id),
            'availability' => 'https://schema.org/InStock',
        ];
    }

    /**
     * The tenant's configured currency code (ISO 4217), or a sensible default.
     */
    protected function tenantCurrencyCode(int $tenantId): string
    {
        $currencyId = TenantSetting::where('tenant_id', $tenantId)->value('currency_id');

        if ($currencyId === null) {
            return (string) config('seo.default_currency', 'USD');
        }

        $code = Currency::where('id', $currencyId)->value('code');

        return (string) ($code ?: config('seo.default_currency', 'USD'));
    }
}
