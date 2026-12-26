<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Response;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Seo\App\Http\Requests\User\SitemapTypeRequest;
use Modules\Seo\App\Support\SeoTenantResolver;

/**
 * The guest-accessible, tenant-resolved SEO surface (REQ-072-003):
 * `sitemap.xml`, `sitemap-{type}.xml`, `robots.txt`.
 *
 * The tenant is resolved from the request host (`tenants.code` subdomain) or
 * a validated `X-Tenant-Id` header via `SeoTenantResolver` — never from the
 * body, never requiring auth. An unresolved tenant renders 404, never a
 * global/default response. Sitemaps are served from pre-generated storage
 * (written by `GenerateSitemapJob`), never computed at request time.
 */
class SeoPublicController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SeoTenantResolver $tenantResolver,
        protected readonly SitemapGeneratorServiceInterface $generator,
    ) {}

    /**
     * Serve the tenant sitemap index, or 404 when none has been generated yet.
     */
    public function sitemapIndex(Request $request): mixed
    {
        $tenantId = $this->resolveTenantOr404($request);

        return $this->serveXml($request, $this->generator->read($tenantId));
    }

    /**
     * Serve one sub-sitemap (`products` / `categories` / `pages` / `brands`).
     */
    public function sitemapType(SitemapTypeRequest $request, string $type): mixed
    {
        $tenantId = $this->resolveTenantOr404($request);

        $version = $request->validated('v');

        return $this->serveXml($request, $this->generator->read($tenantId, $type, $version));
    }

    /**
     * Serve robots.txt — custom override or default pointing at the sitemap.
     */
    public function robots(Request $request): mixed
    {
        $tenantId = $this->resolveTenantOr404($request);

        $content = $this->generator->getRobotsContent($tenantId);

        $response = $this->tenantResolver->cacheByHost($request, Response::make($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, no-cache',
        ]));
        if (! $response->headers->hasCacheControlDirective('no-store')) {
            $response->setEtag(hash('sha256', $tenantId.'|'.$content));
            $response->isNotModified($request);
        }

        return $response;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Resolve the tenant id, or render 404. Returns the id on success.
     */
    protected function resolveTenantOr404(Request $request): int
    {
        $tenantId = $this->tenantResolver->resolve($request);

        if ($tenantId === null) {
            abort(404, __('seo::app.public.tenant-not-resolved'));
        }

        return $tenantId;
    }

    /**
     * Serve the current index or a complete versioned sitemap document.
     */
    protected function serveXml(Request $request, ?string $xml): mixed
    {
        if ($xml === null) {
            abort(404, __('seo::app.public.sitemap-not-generated'));
        }

        return $this->tenantResolver->cacheByHost($request, Response::make($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]));
    }
}
