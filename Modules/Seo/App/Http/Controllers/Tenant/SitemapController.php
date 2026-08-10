<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Seo\App\Jobs\GenerateSitemapJob;

/**
 * Manual sitemap regeneration trigger (same logic as the nightly job).
 * Dispatches the job for the resolved tenant only — the nightly schedule
 * covers all tenants.
 */
class SitemapController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:seo.sitemap.regenerate');
    }

    public function regenerate(): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();

        GenerateSitemapJob::dispatch($tenantId);

        return $this->messageResponse(__('seo::app.redirects.regenerated'), true, 202);
    }
}
