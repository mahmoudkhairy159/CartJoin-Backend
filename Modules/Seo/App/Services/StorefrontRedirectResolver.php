<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Product\App\Contracts\ProductRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectRepositoryInterface;
use Modules\Seo\App\Contracts\StorefrontRedirectResolverInterface;
use Modules\Seo\App\Support\RedirectUrl;
use Modules\Seo\App\Support\StorefrontSeoUrls;

final readonly class StorefrontRedirectResolver implements StorefrontRedirectResolverInterface
{
    public function __construct(
        private SeoRedirectService $rules,
        private SeoRedirectRepositoryInterface $repository,
        private CmsPageServiceInterface $cms,
        private ProductRepositoryInterface $products,
    ) {}

    /** @return array{to: ?string, status: int}|null */
    public function resolve(int $tenantId, string $url, bool $track = false): ?array
    {
        $path = RedirectUrl::relative($url);
        if ($path === null || RedirectUrl::reserved($path)) {
            return null;
        }
        $known = [];
        $isLive = function (string $candidate) use ($tenantId, &$known): bool {
            $pathname = RedirectUrl::pathname($candidate);

            return $known[$pathname] ??= $this->isLive($tenantId, $pathname);
        };
        if ($isLive($path)) {
            return null;
        }

        $history = $this->history($tenantId, $path);
        if (($history['status'] ?? null) === 301) {
            return $history;
        }

        $rule = $this->rules->resolve($tenantId, $path, fn (string $candidate): bool => $isLive($candidate)
            || ($this->history($tenantId, $candidate)['status'] ?? null) === 301);
        if ($rule === null) {
            return $history;
        }

        $to = $rule->to_path;
        if (str_starts_with($to, '/')) {
            $target = $this->history($tenantId, $to);
            if (($target['status'] ?? null) === 410) {
                return $history;
            }
            $to = $target['to'] ?? $to;
            if (RedirectUrl::keys($to)[0] === RedirectUrl::keys($path)[0]) {
                return null;
            }
        }

        if ($track) {
            $this->repository->recordHit($tenantId, (int) $rule->getKey());
        }

        return ['to' => $to, 'status' => $rule->type->value];
    }

    public function knownDestinationIssue(int $tenantId, string $url): ?string
    {
        $relative = RedirectUrl::relative($url, allowFragment: true);
        if ($relative === null
            || ! preg_match('~^/(pages?|product)/[^/]+$~D', RedirectUrl::pathname($relative), $matches)
            || $this->isLive($tenantId, RedirectUrl::pathname($relative))) {
            return null;
        }
        $status = $this->history($tenantId, $relative)['status'] ?? null;
        if ($status === 301) {
            return null;
        }

        return match (true) {
            $status === 410 => 'retired_page',
            $matches[1] === 'product' => 'missing_product',
            default => 'missing_page',
        };
    }

    private function history(int $tenantId, string $path): ?array
    {
        if (! preg_match('~^/(pages?|product)/([^/]+)$~D', RedirectUrl::pathname($path), $matches)) {
            return null;
        }
        [, $kind, $segment] = $matches;
        $slug = rawurldecode($segment);
        $locale = RedirectUrl::locale($path);
        if ($kind === 'product') {
            $alias = $this->products->findPublishedSlugHistory($tenantId, $slug);
            if ($alias === null) {
                return null;
            }
            $locale ??= $alias['locale'] ?? app()->getLocale();
            $paths = StorefrontSeoUrls::productPaths($alias['product']);
            $destination = $paths[$locale] ?? reset($paths);

            return $destination === false ? null : ['to' => $destination, 'status' => 301];
        }
        if ($kind === 'pages') {
            $page = $this->cms->findPublishedBySlug($tenantId, $slug);
            if ($page !== null) {
                $locale ??= app()->getLocale();
                $current = $page->translatedFields()[$locale]['slug'] ?? $page->slug;

                return ['to' => CmsPageSlug::path($current, $locale), 'status' => 301];
            }
        }

        return $this->cms->resolveRedirectHistory($tenantId, $slug, $locale);
    }

    private function isLive(int $tenantId, string $pathname): bool
    {
        if (preg_match('~^/page/([^/]+)$~D', $pathname, $matches)) {
            return $this->cms->findPublishedBySlug($tenantId, rawurldecode($matches[1])) !== null;
        }
        if (preg_match('~^/product/([^/]+)$~D', $pathname, $matches)) {
            return $this->products->hasPublishedSlug($tenantId, rawurldecode($matches[1]));
        }

        return false;
    }
}
