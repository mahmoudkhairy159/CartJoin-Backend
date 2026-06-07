<?php

namespace Modules\Driver\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Http\Requests\Driver\Driver\UpdateDriverImageRequest;
use Modules\Driver\App\Http\Requests\Driver\Driver\UpdateDriverLanguageRequest;
use Modules\Driver\App\Http\Requests\Driver\Driver\UpdateDriverRequest;
use Modules\Driver\App\Http\Requests\Driver\Driver\UpdateDriverThemeRequest;
use Modules\Driver\App\Http\Requests\Driver\Driver\UpdateFcmTokenRequest;
use Modules\Driver\App\resources\Driver\Driver\DriverResource;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteStatusEnum;
use Modules\Maintenance\App\resources\Driver\MaintenanceRoute\MaintenanceRouteResource;
use Modules\Maintenance\App\resources\Driver\ServiceRoute\ServiceRouteResource;
use Modules\Trip\App\Enums\TripStatusEnum;
use Modules\Trip\App\resources\Driver\Trip\TripResource;
use Modules\Vehicle\App\resources\Driver\Vehicle\VehicleResource;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class DriverController extends Controller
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
        $this->middleware('auth:'.$this->guard)->except('getTestToken');
    }

    public function get()
    {
        try {
            /** @var \Modules\Driver\App\Models\Driver $driver */
            $driver = auth($this->guard)->user();
            $this->driverService->updateDriverLastLoginAt($driver);

            if (! $driver->status) {
                return $this->errorResponse(
                    [],
                    __('driver::app.auth.inactive-account-message'),
                    400
                );
            } elseif ($driver->blocked) {
                return $this->errorResponse(
                    [],
                    __('driver::app.auth.blocked-account-message'),
                    400
                );
            }

            $driver->load(['profile', 'license', 'vehicle.lastMaintenanceRoute']);

            return $this->successResponse(
                new DriverResource($driver),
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

    public function updateImage(UpdateDriverImageRequest $request)
    {
        try {
            $updatedDriver = $this->updateAuthenticatedDriver(
                fn ($driver, array $data) => $this->driverService->updateDriverImage($driver->id, $data),
                $request->validated()
            );

            return $this->successResponse(
                new DriverResource($updatedDriver),
                __('driver::app.drivers.data-updated-successfully'),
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

    public function updateLanguage(UpdateDriverLanguageRequest $request)
    {
        try {
            $updatedDriver = $this->updateAuthenticatedDriver(
                fn ($driver, array $data) => $this->driverService->updateDriverLanguage($driver->id, $data),
                $request->validated()
            );

            return $this->successResponse(
                new DriverResource($updatedDriver),
                __('driver::app.drivers.data-updated-successfully'),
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

    public function updateTheme(UpdateDriverThemeRequest $request)
    {
        try {
            $updatedDriver = $this->updateAuthenticatedDriver(
                fn ($driver, array $data) => $this->driverService->updateDriverTheme($driver->id, $data),
                $request->validated()
            );

            return $this->successResponse(
                new DriverResource($updatedDriver),
                __('driver::app.drivers.data-updated-successfully'),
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

    public function setFcmToken(UpdateFcmTokenRequest $request)
    {
        try {
            $data = $request->validated();
            $updated = $this->driverService->setFcmToken($data);
            if ($updated) {
                return $this->messageResponse(
                    __('driver::app.drivers.updated-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('driver::app.drivers.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function logout()
    {
        try {
            auth()->guard($this->guard)->logout();

            return $this->messageResponse(
                __('driver::app.auth.logout.logout_successfully'),
                true,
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

    public function getTestToken()
    {
        try {
            $driver = $this->driverService->first();
            $token = JWTAuth::fromUser($driver);

            return $this->successResponse(

                [
                    'token' => $token,
                    'driver' => new DriverResource($driver),
                ],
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

    public function updateDriverRequest(UpdateDriverRequest $request)
    {
        try {
            $updatedDriver = $this->updateAuthenticatedDriver(
                fn ($driver, array $data) => $this->driverService->update($data, $driver->id),
                $request->validated()
            );

            return $this->successResponse(
                new DriverResource($updatedDriver),
                __('driver::app.drivers.data-updated-successfully'),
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

    private function updateAuthenticatedDriver(callable $update, array $validatedData)
    {
        $driver = auth($this->guard)->user();

        return $update($driver, array_filter($validatedData));
    }

    /**
     * Get the authenticated driver's assigned vehicle.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getVehicle()
    {
        try {
            /** @var \Modules\Driver\App\Models\Driver $driver */
            $driver = auth($this->guard)->user();
            $driver->load([
                'vehicle.vehicleBrand',
                'vehicle.vehicleModel',
                'vehicle.vehicleModelType',
            ]);

            if (! $driver->vehicle) {
                return $this->errorResponse(
                    [],
                    __('driver::app.vehicle.no-vehicle-assigned'),
                    404
                );
            }

            return $this->successResponse(
                new VehicleResource($driver->vehicle),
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

    /**
     * Get the authenticated driver's current in-progress ride.
     *
     * Returns the first active ride found in the following priority:
     * 1. In-progress Trip
     * 2. In-progress ServiceRoute
     * 3. In-progress MaintenanceRoute
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCurrentRide()
    {
        try {
            /** @var \Modules\Driver\App\Models\Driver $driver */
            $driver = auth($this->guard)->user();
            $trip = $this->findInProgressTrip($driver);

            if ($trip) {
                return $this->successResponse($this->buildCurrentRideResponse(1, new TripResource($trip)), '', 200);
            }

            $serviceRoute = $this->findInProgressServiceRoute($driver);

            if ($serviceRoute) {
                return $this->successResponse($this->buildCurrentRideResponse(2, new ServiceRouteResource($serviceRoute)), '', 200);
            }

            $maintenanceRoute = $this->findInProgressMaintenanceRoute($driver);

            if ($maintenanceRoute) {
                return $this->successResponse($this->buildCurrentRideResponse(3, new MaintenanceRouteResource($maintenanceRoute)), '', 200);
            }

            // No active ride found
            return $this->messageResponse(
                __('driver::app.rides.no-current-ride'),
                false,
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    private function findInProgressTrip($driver)
    {
        return $driver->trips()
            ->where('status', TripStatusEnum::IN_PROGRESS->value)
            ->withCount(['stops', 'activePassengers', 'passengers', 'attendedPassengers'])
            ->orderBy('created_at', 'desc')
            ->with([
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select([
                        'id',
                        'driver_stop_seconds',
                        'dynamic_driver_stop_seconds',
                        'additional_driver_stop_seconds',
                        'allow_unlimited_dynamic_driver_stop_seconds',
                        'allow_unlimited_additional_driver_stop_seconds',
                    ]);
                },
                'tenantRoute',
                'routeShift',
                'tenantBranch',
                'vehicle',
                'stops',
                'startPoint',
                'endPoint',
                'currentPoint',
            ])
            ->first();
    }

    private function findInProgressServiceRoute($driver)
    {
        return $driver->serviceRoutes()
            ->where('status', ServiceRouteStatusEnum::IN_PROGRESS->value)
            ->orderBy('created_at', 'desc')
            ->with(['vehicle', 'destination'])
            ->first();
    }

    private function findInProgressMaintenanceRoute($driver)
    {
        return $driver->maintenanceRoutes()
            ->where('status', MaintenanceRouteStatusEnum::IN_PROGRESS->value)
            ->orderBy('created_at', 'desc')
            ->with(['vehicle', 'serviceCenter'])
            ->first();
    }

    private function buildCurrentRideResponse(int $type, $resource): array
    {
        return [
            'type' => $type,
            'data' => $resource,
        ];
    }
}
