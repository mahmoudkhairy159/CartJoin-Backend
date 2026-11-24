<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Seo\App\Jobs\GenerateSitemapJob;

/**
 * Manual sitemap regeneration trigger (same logic as the nightly job).
 * Dispatches the job for the resolved tenant only — the nightly schedule
 * covers all tenants.
 */
class SitemapController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly SitemapGeneratorServiceInterface $generator)
    {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:seo.sitemap.regenerate');
    }

    public function regenerate(): JsonResponse
    {
        GenerateSitemapJob::dispatch($this->tenantId())->onQueue('maintenance');

        return $this->messageResponse(__('seo::app.redirects.regenerated'), true, 202);
    }

    public function status(): JsonResponse
    {
        return $this->successResponse($this->generator->status($this->tenantId()));
    }

    private function tenantId(): int
    {
        return app(TenantContextInterface::class)->id() ?? throw new TenantContextMissing(static::class);
    }
}
