<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\resources\Tenant\Category\CategoryDropdownCollection;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\UpdateHomeConfigRequest;

/**
 * The acting tenant's home-page layout (`home_config`) — REQ-073-002.
 *
 * A dedicated controller so the home-layout permission
 * (`storefront.home.manage`) can be granted independently of the broader
 * settings permission. Also exposes the category choices for that layout.
 */
class StorefrontHomeConfigController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected StorefrontSettingsServiceInterface $settingsService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:storefront.home.manage']);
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

            return $this->successResponse([
                'home_config' => $settings->home_config,
            ]);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }

    public function categories(Request $request, CategoryServiceInterface $categoryService): JsonResponse
    {
        $tenantId = $this->tenantId();
        if ($tenantId === null) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        $search = $request->query('search');
        $filters = ['tenantId' => $tenantId];
        if (is_string($search) && trim($search) !== '') {
            $filters['search'] = trim($search);
        }

        $categories = $categoryService->listForDropdown(
            $filters,
            ApiPagination::limit($request->query('per_page'), 100),
        );

        return $this->successResponse(new CategoryDropdownCollection($categories));
    }

    public function update(UpdateHomeConfigRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $settings = $this->settingsService->update(
                ['home_config' => $request->validatedHomeConfig()],
                $tenantId,
            );

            return $this->successResponse(
                ['home_config' => $settings->home_config],
                __('storefront::app.home-config.updated-successfully'),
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
