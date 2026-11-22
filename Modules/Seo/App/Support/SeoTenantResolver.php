<?php

declare(strict_types=1);

namespace Modules\Seo\App\Support;

use App\Services\Tenancy\StorefrontTenantResolver as CanonicalStorefrontTenantResolver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** @deprecated Inject the canonical application tenancy resolver directly. */
final readonly class SeoTenantResolver
{
    public function __construct(private CanonicalStorefrontTenantResolver $resolver) {}

    public function resolve(Request $request): ?int
    {
        return $this->resolver->resolve($request);
    }

    public function cacheByHost(Request $request, Response $response): Response
    {
        $selectors = ['X-Tenant-ID', 'X-Tenant-Code', 'Authorization', 'Cookie'];
        $response->setVary($selectors, false);
        foreach ($selectors as $selector) {
            if ($request->headers->has($selector)) {
                $response->headers->set('Cache-Control', 'private, no-store');

                return $response;
            }
        }

        if ($request->has('token')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
