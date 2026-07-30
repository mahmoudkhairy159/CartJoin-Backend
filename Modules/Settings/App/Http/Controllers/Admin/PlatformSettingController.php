<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\UpdatePlatformSettingRequest;
use Modules\Settings\App\resources\Admin\PlatformSetting\PlatformSettingResource;

/**
 * Platform-wide settings, Admin surface only (REQ-032-001).
 *
 * Not tenant-scoped by definition — there is no tenant dimension to isolate,
 * so the only gate is guard + permission (Constitution Principle IV).
 */
class PlatformSettingController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected PlatformSettingServiceInterface $platformSettingService
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:settings.platform.show'])->only(['index']);
        $this->middleware(['permission:settings.platform.manage'])->only(['update']);
    }

    /**
     * Every registered platform setting merged with its persisted value.
     * Encrypted values are masked (REQ-032-008).
     */
    public function index(): JsonResponse
    {
        try {
            $settings = $this->platformSettingService->all();

            return $this->successResponse(
                PlatformSettingResource::collection(array_values($settings))
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update one or more registered keys. Unknown keys and type-mismatched
     * values are already rejected 422 by the Form Request.
     */
    public function update(UpdatePlatformSettingRequest $request): JsonResponse
    {
        try {
            $this->platformSettingService->update($request->validated());

            return $this->messageResponse(
                __('settings::app.platform-settings.updated-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
