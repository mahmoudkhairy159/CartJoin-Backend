<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\User\CmsPage;

use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\resources\BaseCmsPageResource;
use Modules\Cms\App\Support\CmsContent;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Support\StorefrontSeoUrls;

/**
 * Public storefront view — serialises only the locale the guest asked for,
 * without the full per-locale translations bundle.
 */
class CmsPageResource extends BaseCmsPageResource
{
    public function __construct($resource, private readonly bool $preview = false)
    {
        parent::__construct($resource);
    }

    public function toArray($request): array
    {
        $data = parent::toArray($request);
        $translations = $this->resource->translatedFields();
        $locale = app()->getLocale();
        $resolvedLocale = isset($translations[$locale]) ? $locale : (isset($translations['en']) ? 'en' : array_key_first($translations));
        $translation = $translations[$resolvedLocale] ?? [];
        $paths = CmsPageSlug::localizedPaths($translations);

        $canonical = $paths[$resolvedLocale] ?? CmsPageSlug::path($this->slug, $resolvedLocale);
        $content = app(CmsContent::class)->html($translation['content'] ?? null);
        $data = array_replace($data, [
            'title' => $translation['title'] ?? null,
            'content' => $content,
            'rendered_html' => $content,
            'meta_title' => $translation['meta_title'] ?? null,
            'meta_description' => $translation['meta_description'] ?? null,
            'revision' => $this->preview ? $this->revision : $this->published_revision,
            'updated_at' => $this->preview ? $data['updated_at'] : ($this->live_updated_at?->toIso8601String() ?? $data['updated_at']),
            'content_locale' => $resolvedLocale,
            'canonical_path' => $canonical,
            'localized_paths' => (object) $paths,
        ]);

        if ($request->routeIs('user-api.cms.pages.index')) {
            return $data;
        }

        $social = collect($data['media'] ?? [])->firstWhere('is_social', true);
        $defaults = [
            'title' => $data['meta_title'] ?: $data['title'],
            'description' => $data['meta_description'] ?: $content,
            'og_image_url' => $social['url'] ?? null,
        ];
        if ($this->preview) {
            $data['seo'] = $defaults + ['canonical_url' => null, 'noindex' => true, 'og_image' => $defaults['og_image_url']];
        } else {
            $tenantId = (int) $this->tenant_id;
            $meta = app(SeoServiceInterface::class)->getMeta(SeoEntityType::PAGE, (int) $this->id, $tenantId, $resolvedLocale, $defaults);
            $data['seo'] = app(StorefrontSeoUrls::class)->present($tenantId, $resolvedLocale ?? 'en', $paths, $meta);
        }
        $data['blocks'] = empty($this->blocks) ? [] : app(ContentBlockServiceInterface::class)
            ->resolvePlacements((int) $this->tenant_id, $this->blocks, $this->preview);

        return $data;
    }
}
