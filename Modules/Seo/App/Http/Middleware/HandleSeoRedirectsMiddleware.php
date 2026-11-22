<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Support\SeoTenantResolver;

/**
 * Applies tenant-configured URL redirects to public requests (REQ-072-004).
 *
 * On every request: resolve the tenant (host/header), look up an active
 * `seo_redirects` row matching the request path for that tenant, and — on a
 * match — atomically increment `hit_count` and return the HTTP redirect
 * (status from the row's `type`, 301/302). On no match (or no resolvable
 * tenant), pass through unaffected.
 *
 * Registered as a route-group middleware on Seo's public `web.php` routes
 * (the codebase convention — no module self-registers global middleware).
 */
class HandleSeoRedirectsMiddleware
{
    public function __construct(
        protected readonly SeoTenantResolver $tenantResolver,
        protected readonly SeoServiceInterface $seoService,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        // Global middleware, so the API surface passes straight through: a
        // storefront redirect must never rewrite an API call.
        if ($request->is('api/*')) {
            return $next($request);
        }

        $tenantId = $this->tenantResolver->resolve($request);

        if ($tenantId === null) {
            return $next($request);
        }

        $path = '/'.ltrim($request->path(), '/');

        $redirect = $this->seoService->resolveRedirect($tenantId, $path);

        if ($redirect === null) {
            return $next($request);
        }

        // Atomic hit tracking — concurrent crawlers must not lose increments.
        $redirect->increment('hit_count');

        $to = $redirect->to_path;
        $to = str_starts_with($to, 'http') ? $to : '/'.ltrim($to, '/');

        return $this->tenantResolver->cacheByHost($request, new RedirectResponse($to, $redirect->type->value));
    }
}
