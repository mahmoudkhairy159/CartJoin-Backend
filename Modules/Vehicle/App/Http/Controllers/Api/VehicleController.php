<?php

namespace Modules\Vehicle\App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\VehicleServiceInterface;
use Modules\Vehicle\App\Models\VehicleModel;
use Modules\Vehicle\App\resources\Api\Vehicle\VehicleCollection;
use Modules\Vehicle\App\resources\Api\Vehicle\VehicleModelResource;
use Modules\Vehicle\App\resources\Api\Vehicle\VehicleResource;
use Modules\Vehicle\App\resources\Api\Vehicle\VehicleTypeGroupedResource;

class VehicleController extends Controller
{
    use ApiResponseTrait;

    protected $vehicleService;

    protected $_config;

    protected $guard;

    public function __construct(VehicleServiceInterface $vehicleService)
    {
        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleService = $vehicleService;
    }

    public function index()
    {

        $with = ['vehicleBrand', 'lastMaintenanceRoute', 'driver', 'vehicleModel', 'vehicleModelType', 'country', 'createdBy', 'updatedBy', 'specialOptions'];
        $filters = request()->all();
        $filters['status'] = 1;
        $filters['approved'] = 1;
        try {
            $data = $this->vehicleService->list($filters, $with);

            return $this->successResponse(new VehicleCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function show($id)
    {
        try {
            $with = ['vehicleBrand', 'lastMaintenanceRoute', 'driver', 'vehicleModel', 'vehicleModelType', 'country', 'createdBy', 'updatedBy', 'specialOptions'];
            $filters = request()->all();
            $filters['status'] = 1;
            $filters['approved'] = 1;
            $data = $this->vehicleService->find($id, $with, $filters);

            return $this->successResponse(new VehicleResource($data));
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

 
}
