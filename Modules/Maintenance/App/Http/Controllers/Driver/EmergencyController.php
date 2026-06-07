<?php

namespace Modules\Maintenance\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\EmergencyInterface;
use Modules\Maintenance\App\Http\Requests\Driver\Emergency\SubmitEmergencyRequest;
use Modules\Maintenance\App\resources\Driver\Emergency\EmergencyCollection;
use Modules\Maintenance\App\resources\Driver\Emergency\EmergencyResource;

class EmergencyController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'driver-api';

    protected EmergencyInterface $emergencyService;

    public function __construct(EmergencyInterface $emergencyService)
    {
        $this->emergencyService = $emergencyService;
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    public function index()
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $with = ['trip', 'vehicle', 'serviceCenter', 'replacementDriver', 'replacementVehicle', 'maintenanceRoute'];
            $filters = request()->all();
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');
            $emergencies = $this->emergencyService->driverList((int) $driver->id, $filters, $with, [], $sortBy, $sortDirection, $perPage);

            return $this->successResponse(new EmergencyCollection($emergencies));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.emergency.not-found'),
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

    public function getByTripId(int $tripId)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $with = ['trip', 'vehicle', 'serviceCenter', 'replacementDriver', 'replacementVehicle', 'maintenanceRoute'];

            $emergency = $this->emergencyService->driverFindByTripId(
                (int) $driver->id,
                $tripId,
                $with
            );

            return $this->successResponse(new EmergencyResource($emergency));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.emergency.not-found'),
                404
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.emergency.not-found'),
                403
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function show(int $id)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $with = ['trip', 'vehicle', 'serviceCenter', 'replacementDriver', 'replacementVehicle', 'maintenanceRoute'];
            $emergency = $this->emergencyService->driverFind((int) $driver->id, $id, $with);

            return $this->successResponse(new EmergencyResource($emergency));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.emergency.not-found'),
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

    public function submit(SubmitEmergencyRequest $request)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $data = $request->validated();

            // Get vehicle_id from assigned vehicle if not provided
            if (! isset($data['vehicle_id']) && $driver->vehicle) {
                $data['vehicle_id'] = $driver->vehicle->id;
            }

            $emergency = $this->emergencyService->submit((int) $driver->id, $data);
            $emergency->load(['trip', 'vehicle', 'serviceCenter']);

            return $this->successResponse(
                new EmergencyResource($emergency),
                __('maintenance::app.emergency.created-successfully'),
                201
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.emergency.created-failed'),
                422
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.emergency.created-failed'),
                500
            );
        }
    }
}
