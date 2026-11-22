<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Http\Resources\Admin\Storefront\StorefrontSettingsResource;

/**
 * Platform-Admin read-only oversight of any tenant's storefront settings
 * (REQ-073-001). The tenant is selected via the `?tenant_id=` query param — a
 * sanctioned Principle-I exception for the platform-admin surface (matching
 * Banner / Settings). Writes are not exposed here.
 */
class StorefrontSettingsController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected StorefrontSettingsServiceInterface $settingsService,
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:storefront.settings.show']);
    }

    public function show(): JsonResponse
    {
        try {
            $tenantId = filter_var(request()->query('tenant_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($tenantId === false) {
                return $this->errorResponse(
                    [],
                    __('storefront::app.settings.tenant-id-required'),
                    422,
                );
            }

            $settings = $this->settingsService->get($tenantId);

            return $this->successResponse(new StorefrontSettingsResource($settings));
        } catch (RecordNotFoundException) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (Exception $exception) {
            report($exception);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }
}
