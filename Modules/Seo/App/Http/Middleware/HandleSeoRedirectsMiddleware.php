<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Seo\App\Services\StorefrontRedirectResolver;
use Modules\Seo\App\Support\RedirectUrl;
use Modules\Seo\App\Support\SeoTenantResolver;

final class HandleSeoRedirectsMiddleware
{
    public function __construct(
        private readonly SeoTenantResolver $tenantResolver,
        private readonly StorefrontRedirectResolver $redirects,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || RedirectUrl::reserved($request->getPathInfo())) {
            return $next($request);
        }

        $tenantId = $this->tenantResolver->resolve($request);
        if ($tenantId === null) {
            return $next($request);
        }
        $query = (string) $request->server('QUERY_STRING', '');
        $path = $request->getPathInfo().($query === '' ? '' : '?'.$query);
        $redirect = $this->redirects->resolve($tenantId, $path, track: true);
        if ($redirect === null) {
            return $next($request);
        }
        $response = $redirect['status'] === 410
            ? response('', 410)
            : new RedirectResponse($redirect['to'], $redirect['status']);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setVary('Accept-Language', false);

        return $this->tenantResolver->cacheByHost($request, $response);
    }
}
