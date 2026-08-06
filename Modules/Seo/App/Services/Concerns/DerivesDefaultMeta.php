<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services\Concerns;

use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Enums\SeoEntityType;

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
    protected function deriveDefaultMeta(SeoEntityType $entityType, int $entityId, int $tenantId): array
    {
        return match ($entityType) {
            SeoEntityType::PRODUCT => $this->deriveFromProduct($entityId, $tenantId),
            SeoEntityType::CATEGORY => $this->deriveFromCategory($entityId, $tenantId),
            SeoEntityType::PAGE => $this->deriveFromPage($entityId, $tenantId),
            SeoEntityType::BRAND => $this->deriveFromBrand($entityId, $tenantId),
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
            'canonical_url' => null,
            'og_image' => $entity['og_image'] ?? null,
            'og_image_url' => $entity['og_image_url'] ?? null,
            'noindex' => false,
            'override_id' => null,
        ];
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromProduct(int $entityId, int $tenantId): array
    {
        $product = Product::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($product === null) {
            return $this->buildBlock([]);
        }

        $title = $product->meta_title ?: ($product->name ?: $product->slug);

        return $this->buildBlock([
            'title' => $title,
            'description' => $product->meta_description ?: $product->description ?: $product->short_description,
            'og_image' => $product->image,
            'og_image_url' => $product->image_url,
        ]);
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromCategory(int $entityId, int $tenantId): array
    {
        $category = Category::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($category === null) {
            return $this->buildBlock([]);
        }

        return $this->buildBlock([
            'title' => $category->meta_title ?: $category->name,
            'description' => $category->meta_description ?: $category->description,
            'og_image' => $category->image,
            'og_image_url' => $category->image_url,
        ]);
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromPage(int $entityId, int $tenantId): array
    {
        $page = CmsPage::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($page === null) {
            return $this->buildBlock([]);
        }

        return $this->buildBlock([
            'title' => $page->meta_title ?: $page->title,
            'description' => $page->meta_description,
        ]);
    }

    /**
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, og_image_url:?string, noindex:bool, override_id:null}
     */
    protected function deriveFromBrand(int $entityId, int $tenantId): array
    {
        $brand = Brand::where('id', $entityId)->where('tenant_id', $tenantId)->first();

        if ($brand === null) {
            return $this->buildBlock([]);
        }

        return $this->buildBlock([
            'title' => $brand->name,
            'description' => $brand->description,
            'og_image' => $brand->image,
            'og_image_url' => $brand->image_url,
        ]);
    }
}
