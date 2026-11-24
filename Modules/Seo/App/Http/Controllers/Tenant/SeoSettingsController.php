<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Seo\App\Contracts\SeoSettingsServiceInterface;
use Modules\Seo\App\Http\Requests\Tenant\SeoSettings\UpdateSeoSettingsRequest;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoSettingsResource;

/**
 * The 6 `tenant_settings` SEO fields (REQ-072-003 settings surface). Exposes
 * only those fields — never the whole TenantSetting row.
 */
class SeoSettingsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly SeoSettingsServiceInterface $settings)
    {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:seo.settings.manage');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function show(): JsonResponse
    {
        $settings = $this->settings->get($this->resolvedTenantId());

        return $this->successResponse(
            new SeoSettingsResource($settings),
            __('seo::app.settings.retrieved'),
        );
    }

    public function update(UpdateSeoSettingsRequest $request): JsonResponse
    {
        $settings = $this->settings->update($this->resolvedTenantId(), $request->validated(), Auth::guard('tenant-api')->user());

        return $this->successResponse(
            new SeoSettingsResource($settings),
            __('seo::app.settings.updated'),
        );
    }

    public function validateRobots(UpdateSeoSettingsRequest $request): JsonResponse
    {
        return $this->successResponse($this->settings->validateRobots($request->validated('seo_robots_custom')));
    }
}
