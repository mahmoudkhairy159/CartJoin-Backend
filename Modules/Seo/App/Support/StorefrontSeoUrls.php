<?php

declare(strict_types=1);

namespace Modules\Seo\App\Support;

use Modules\Product\App\Models\Product;
use Modules\Product\App\Support\ProductSlug;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Models\Tenant;

final readonly class StorefrontSeoUrls
{
    public const LOCALES = ['en', 'ar'];

    public function __construct(private TenantDomainServiceInterface $domains) {}

    public function origin(int $tenantId, ?string $tenantCode = null): ?string
    {
        $primary = $this->domains->canonicalUrl($tenantId);
        if ($primary !== null) {
            return $primary;
        }

        $tenantCode ??= Tenant::withoutActiveScope()->whereKey($tenantId)->value('code');
        $base = parse_url((string) config('seo.storefront_base_url', config('app.url')));
        if (! $tenantCode || ! is_array($base) || ! isset($base['host']) || ! in_array($base['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($base['host']);
        $firstLabel = explode('.', $host)[0];
        if (strtolower((string) config('tenancy.storefront_subdomain_aliases.'.$firstLabel, $firstLabel)) !== strtolower($tenantCode)) {
            $host = strtolower($tenantCode).'.'.$host;
        }

        return $base['scheme'].'://'.$host.(isset($base['port']) ? ':'.$base['port'] : '');
    }

    public static function localizedPaths(string $path, array $query = []): array
    {
        $paths = [];
        foreach (self::LOCALES as $locale) {
            $paths[$locale] = $path.'?'.http_build_query($query + ['lang' => $locale], '', '&', PHP_QUERY_RFC3986);
        }

        return $paths;
    }

    public static function productSlug(Product $product, string $locale): ?string
    {
        $translation = $product->translate($locale, false);
        if ($translation === null) {
            return null;
        }

        $slug = $translation->slug ?: $product->getRawOriginal('slug');

        return is_string($slug) && ProductSlug::valid($slug) ? $slug : null;
    }

    public static function productPaths(Product $product): array
    {
        $paths = [];
        foreach (self::LOCALES as $locale) {
            $slug = self::productSlug($product, $locale);
            if ($slug !== null) {
                $paths[$locale] = '/product/'.rawurlencode($slug).'?lang='.$locale;
            }
        }

        return $paths;
    }

    public static function canonical(?string $value, ?string $origin): ?string
    {
        if ($value === null || $value === '' || preg_match('~[\\\\\x00-\x20]~', $value)) {
            return null;
        }

        $parts = parse_url($value);
        if (! is_array($parts) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return RedirectUrl::relative($value) === null ? null : ($origin ?? '').$value;
        }

        if ($origin === null || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $authority = strtolower($parts['scheme'].'://'.$parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');

        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        return $authority === $origin && RedirectUrl::relative($path) !== null ? $origin.$path : null;
    }

    public function present(int $tenantId, string $locale, array $paths, array $meta = [], ?array $jsonLd = null): array
    {
        $origin = $this->origin($tenantId);
        $localized = array_map(static fn (string $path): string => ($origin ?? '').$path, $paths);
        $alternates = $localized;
        foreach ($meta['locale_indexing'] ?? [] as $language => $policy) {
            $override = self::canonical($policy['canonical_url'], $origin);
            if ($policy['noindex'] || ($override !== null && $override !== ($localized[$language] ?? null))) {
                unset($alternates[$language]);
            }
        }

        return [
            'title' => $meta['title'] ?? null,
            'description' => $meta['description'] ?? null,
            'canonical_url' => self::canonical($meta['canonical_url'] ?? null, $origin)
                ?? $localized[$locale] ?? ($localized[array_key_first($localized)] ?? null),
            'canonical_origin' => $origin,
            'localized_paths' => (object) (! empty($meta['noindex']) ? [] : $alternates),
            'og_image' => $meta['og_image_url'] ?? $meta['og_image'] ?? null,
            'noindex' => (bool) ($meta['noindex'] ?? false),
            'json_ld' => $jsonLd,
        ];
    }
}
