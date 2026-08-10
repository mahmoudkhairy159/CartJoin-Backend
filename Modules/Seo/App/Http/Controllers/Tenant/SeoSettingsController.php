<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Seo\App\Http\Requests\Tenant\SeoSettings\UpdateSeoSettingsRequest;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoSettingsResource;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * The 6 `tenant_settings` SEO fields (REQ-072-003 settings surface). Exposes
 * only those fields — never the whole TenantSetting row.
 */
class SeoSettingsController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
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
        $settings = $this->loadSettings($this->resolvedTenantId());

        return $this->successResponse(
            new SeoSettingsResource($settings),
            __('seo::app.settings.retrieved'),
        );
    }

    public function update(UpdateSeoSettingsRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();

        $payload = array_filter($request->validated(), fn ($value) => $value !== null);
        $payload['seo_noindex_out_of_stock'] = $request->boolean('seo_noindex_out_of_stock') ? 1 : 0;

        $settings = $this->loadSettings($tenantId);
        $settings->update($payload);

        return $this->successResponse(
            new SeoSettingsResource($settings->fresh()),
            __('seo::app.settings.updated'),
        );
    }

    protected function loadSettings(int $tenantId): TenantSetting
    {
        return TenantSetting::firstOrCreate(
            ['tenant_id' => $tenantId],
            ['seo_sitemap_change_frequency' => 'weekly'],
        );
    }
}
