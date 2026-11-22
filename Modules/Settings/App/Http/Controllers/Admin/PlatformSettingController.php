<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\UpdatePlatformSettingRequest;
use Modules\Settings\App\Services\SettingRevisions;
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
            return app(SettingRevisionReadInterface::class)->read('platform', null, fn () => $this->successResponse(
                PlatformSettingResource::collection(array_values($this->platformSettingService->all()))
            ));
        } catch (Exception $e) {
            Log::error('Could not read platform settings.', ['exception_type' => $e::class]);

            return $this->errorResponse(
                [],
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
            $this->platformSettingService->update($request->validated(), SettingRevisions::expected($request));

            return $this->messageResponse(
                __('settings::app.platform-settings.updated-successfully'),
                true,
                200
            )->header(SettingRevisions::HEADER, (string) app(SettingRevisionReadInterface::class)->current('platform', null));
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Could not update platform settings.', ['exception_type' => $e::class]);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
