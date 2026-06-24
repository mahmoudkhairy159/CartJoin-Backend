<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Contracts\TenantAdminServiceInterface;
use Modules\Tenant\App\Http\Requests\Tenant\TenantAdmin\UpdateTenantAdminNotificationSettingsRequest;
use Modules\Tenant\App\resources\Tenant\TenantAdminNotificationSetting\TenantAdminNotificationSettingResource;

class TenantAdminNotificationSettingController extends Controller
{
    use ApiResponseTrait;

    protected $tenantAdminService;

    protected $_config;

    protected $guard;

    public function __construct(TenantAdminServiceInterface $tenantAdminService)
    {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantAdminService = $tenantAdminService;
        $this->middleware('auth:'.$this->guard);
    }

    public function get()
    {
        try {
            $tenantAdmin = auth($this->guard)->user();
            $data = $this->tenantAdminService->getTenantAdminNotificationSettings($tenantAdmin);

            return $this->successResponse(
                new TenantAdminNotificationSettingResource($data),
                __('tenant::app.tenant.notifications.settings-retrieved'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function update(UpdateTenantAdminNotificationSettingsRequest $request)
    {
        try {
            $tenantAdmin = auth($this->guard)->user();
            $data = $request->validated();

            $updated = $this->tenantAdminService->updateTenantAdminNotificationSettings($tenantAdmin, $data);

            return $this->successResponse(
                new TenantAdminNotificationSettingResource($updated),
                __('tenant::app.tenant.notifications.settings-updated'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
