<?php

namespace Modules\Vehicle\App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\VehicleModelTypeServiceInterface;
use Modules\Vehicle\App\resources\Api\VehicleModelType\VehicleModelTypeCollection;
use Modules\Vehicle\App\resources\Api\VehicleModelType\VehicleModelTypeResource;

class VehicleModelTypeController extends Controller
{
    use ApiResponseTrait;

    protected $vehicleModelTypeService;

    protected $_config;

    protected $guard;

    protected $with = ['brand', 'model'];

    /**
     * Constructor for VehicleModelTypeController
     *
     * @param  VehicleModelTypeServiceInterface  $vehicleModelTypeService  Service for handling vehicle model type operations
     */
    public function __construct(VehicleModelTypeServiceInterface $vehicleModelTypeService)
    {
        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleModelTypeService = $vehicleModelTypeService;
        // permissions
        // $this->middleware('auth:' . $this->guard);
    }

    /**
     * Display a listing of vehicle model types
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of vehicle model types
     *
     * @throws \Exception When something goes wrong retrieving the model types
     */
    public function index()
    {
        try {
            $data = $this->vehicleModelTypeService->list(request()->all(), $this->with);

            return $this->successResponse(VehicleModelTypeResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show the specified vehicle model type
     *
     * @param  string  $id  The ID of the vehicle model to show
     * @return \Illuminate\Http\JsonResponse Returns vehicle model resource
     *
     * @throws ModelNotFoundException When model not found
     * @throws \Exception When retrieval fails
     */
    public function show($id)
    {
        try {
            $data = $this->vehicleModelTypeService->find($id, $this->with);

            return $this->successResponse(new VehicleModelTypeResource($data));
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

    /**
     * Get all vehicle model types for a specific brand model
     *
     * @param  string  $model_id  The ID of the vehicle model to filter types by
     * @return \Illuminate\Http\JsonResponse Returns collection of vehicle models for the given model
     *
     * @throws \Exception When retrieval fails
     */
    public function getByModelId($model_id)
    {
        try {
            $data = $this->vehicleModelTypeService->getByModelId($model_id, $this->with);

            return $this->successResponse(new VehicleModelTypeCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }
}
