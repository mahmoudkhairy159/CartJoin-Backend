<?php

namespace Modules\Driver\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Http\Requests\Driver\Driver\UpdateDriverNotificationSettingsRequest;
use Modules\Driver\App\resources\Driver\Driver\DriverNotificationSettingResource;

class DriverNotificationSettingController extends Controller
{
    use ApiResponseTrait;

    protected $driverService;

    protected $_config;

    protected $guard;

    public function __construct(DriverServiceInterface $driverService)
    {
        $this->guard = 'driver-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->driverService = $driverService;
        $this->middleware('auth:'.$this->guard);
    }

    public function get()
    {
        try {
            $driver = auth($this->guard)->user();
            $data = $this->driverService->getDriverNotificationSettings($driver);

            return $this->successResponse(
                new DriverNotificationSettingResource($data),
                '',
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function update(UpdateDriverNotificationSettingsRequest $request)
    {
        try {
            $driver = auth($this->guard)->user();
            $data = $request->validated();

            $updated = $this->driverService->updateDriverNotificationSettings($driver, $data);

            return $this->successResponse(
                new DriverNotificationSettingResource($updated),
                '',
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
