<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\UpdateStorefrontSettingsRequest;
use Modules\Storefront\App\Http\Resources\Tenant\Storefront\StorefrontSettingsResource;

/**
 * The acting tenant's OWN storefront settings (REQ-073-001).
 *
 * No {id} route segment and no `tenant_id` body field: the tenant is resolved
 * from the JWT every time, so cross-tenant access is unrepresentable. tenant_id
 * is read lazily per action (not cached in the constructor) per the 030
 * constructor-caching lesson.
 */
class StorefrontSettingsController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected StorefrontSettingsServiceInterface $settingsService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:storefront.settings.manage']);
    }

    protected function tenantId(): ?int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return $tenantId === null ? null : (int) $tenantId;
    }

    public function show(): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $settings = $this->settingsService->get($tenantId);

            return $this->successResponse(new StorefrontSettingsResource($settings));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }

    public function update(UpdateStorefrontSettingsRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $settings = $this->settingsService->update($request->validatedSettings(), $tenantId);

            return $this->successResponse(
                new StorefrontSettingsResource($settings),
                __('storefront::app.settings.updated-successfully'),
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }
}
