<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Response;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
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

        return $this->serveXml($this->generator->indexPath($tenantId));
    }

    /**
     * Serve one sub-sitemap (`products` / `categories` / `pages` / `brands`).
     */
    public function sitemapType(Request $request, string $type): mixed
    {
        $this->resolveTenantOr404($request);

        $allowed = ['products', 'categories', 'pages', 'brands'];
        if (! in_array($type, $allowed, true)) {
            abort(404, __('seo::app.errors.not-found'));
        }

        return $this->serveXml($this->generator->subPath($this->resolvedTenantId($request), $type));
    }

    /**
     * Serve robots.txt — custom override or default pointing at the sitemap.
     */
    public function robots(Request $request): mixed
    {
        $tenantId = $this->resolveTenantOr404($request);

        $content = $this->generator->getRobotsContent($tenantId);

        return Response::make($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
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
     * Re-resolve (cheap) for sub-sitemap path construction — the request was
     * already tenant-validated by resolveTenantOr404() in the same request.
     */
    protected function resolvedTenantId(Request $request): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Stream a generated XML file from storage with a 1-hour cache header,
     * or 404 when the file does not exist (sitemap not generated yet).
     */
    protected function serveXml(string $absolutePath): mixed
    {
        if (! file_exists($absolutePath)) {
            abort(404, __('seo::app.public.sitemap-not-generated'));
        }

        return Response::make(file_get_contents($absolutePath), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
