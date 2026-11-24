<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services\Concerns;

use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Support\StorefrontSeoUrls;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;

/**
 * Derives a sensible default SEO meta block from an entity when no explicit
 * `SeoMetaOverride` exists (REQ-072-005 — the block must always be complete).
 *
 * Defaults prefer each model's own SEO-oriented columns when present
 * (`meta_title`, `meta_description`), falling back to its human-oriented
 * `name`/`title`/`description`/`slug`. The canonical URL is left null here
 * — without the storefront routing/base domain, a fabricated URL would be
 * worse than null; the storefront layer (073) composes the real URL.
 *
 * Reads from the dependency modules' models directly (read-only), mirroring
 * the cross-module read pattern Review/Dashboard use.
 */
trait DerivesDefaultMeta
{
    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveDefaultMeta(SeoEntityType $entityType, int $entityId, int $tenantId, string $locale): array
    {
        return match ($entityType) {
            SeoEntityType::PRODUCT => $this->deriveFromProduct($entityId, $tenantId, $locale),
            SeoEntityType::CATEGORY => $this->deriveFromCategory($entityId, $tenantId, $locale),
            SeoEntityType::PAGE => $this->deriveFromPage($entityId, $tenantId, $locale),
            SeoEntityType::BRAND => $this->deriveFromBrand($entityId, $tenantId, $locale),
        };
    }

    /**
     * @param  array<string,mixed>  $entity
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function buildBlock(array $entity): array
    {
        return [
            'title' => $entity['title'] ?? null,
            'description' => $entity['description'] ?? null,
            'keywords' => null,
            'canonical_url' => $entity['canonical_url'] ?? null,
            'og_image' => $entity['og_image'] ?? null,
            'og_image_url' => $entity['og_image_url'] ?? null,
            'noindex' => false,
            'override_id' => null,
        ];
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromProduct(int $entityId, int $tenantId, string $locale): array
    {
        $product = Product::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($product === null) {
            return $this->buildBlock([]);
        }

        $translation = $product->translate($locale, true);
        $template = $this->seoTemplate($tenantId, 'product', $locale);

        return $this->buildBlock([
            'title' => $translation?->meta_title ?: ($template['heading'] ?? null) ?: ($translation?->name ?: $product->slug),
            'description' => $translation?->meta_description ?: ($template['description'] ?? null) ?: ($translation?->description ?: $translation?->short_description),
            'canonical_url' => StorefrontSeoUrls::productPaths($product)[$locale] ?? null,
            'og_image' => $product->image,
            'og_image_url' => $product->image_url,
        ]);
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromCategory(int $entityId, int $tenantId, string $locale): array
    {
        $category = Category::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($category === null) {
            return $this->buildBlock([]);
        }

        $translation = $category->translate($locale, true);
        $template = $this->seoTemplate($tenantId, 'shop', $locale);

        return $this->buildBlock([
            'title' => $translation?->meta_title ?: ($template['heading'] ?? null) ?: $translation?->name,
            'description' => $translation?->meta_description ?: ($template['description'] ?? null) ?: $translation?->description,
            'canonical_url' => StorefrontSeoUrls::localizedPaths('/shop', ['categoryId' => $entityId])[$locale] ?? null,
            'og_image' => $category->image,
            'og_image_url' => $category->image_url,
        ]);
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromPage(int $entityId, int $tenantId, string $locale): array
    {
        $page = CmsPage::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($page === null) {
            return $this->buildBlock([]);
        }

        $translation = $page->translate($locale, true);
        $template = $this->seoTemplate($tenantId, 'page', $locale);

        return $this->buildBlock([
            'title' => $translation?->meta_title ?: ($template['heading'] ?? null) ?: $translation?->title,
            'description' => $translation?->meta_description ?: ($template['description'] ?? null) ?: $translation?->content,
            'canonical_url' => CmsPageSlug::localizedPaths($page->translatedFields())[$locale] ?? null,
        ]);
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromBrand(int $entityId, int $tenantId, string $locale): array
    {
        $brand = Brand::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($brand === null) {
            return $this->buildBlock([]);
        }

        $translation = $brand->translate($locale, true);

        return $this->buildBlock([
            'title' => $translation?->name,
            'description' => $translation?->description,
            'canonical_url' => StorefrontSeoUrls::localizedPaths('/shop', ['brandId' => $entityId])[$locale] ?? null,
            'og_image' => $brand->image,
            'og_image_url' => $brand->image_url,
        ]);
    }

    protected function seoTemplate(int $tenantId, string $type, string $locale): array
    {
        return app(StorefrontDesignServiceInterface::class)->published($tenantId)->templates[$type][$locale] ?? [];
    }
}
