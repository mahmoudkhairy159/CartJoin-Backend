<?php

namespace Modules\Vehicle\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\VehicleModelServiceInterface;
use Modules\Vehicle\App\resources\Driver\VehicleModel\VehicleModelResource;

class VehicleModelController extends Controller
{
    use ApiResponseTrait;

    protected $vehicleModelService;

    protected $_config;

    protected $guard;

    protected $with = ['brand', 'country'];

    /**
     * Constructor for VehicleModelController
     *
     * @param  VehicleModelServiceInterface  $vehicleModelService  Service for handling vehicle model operations
     */
    public function __construct(VehicleModelServiceInterface $vehicleModelService)
    {
        $this->guard = 'vendor-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleModelService = $vehicleModelService;
        // permissions
        // $this->middleware('auth:' . $this->guard);
    }

    /**
     * Display a listing of vehicle models
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of vehicle models
     *
     * @throws \Exception When something goes wrong retrieving the models
     */
    public function index()
    {
        try {
            $data = $this->vehicleModelService->list(request()->all(), $this->with);

            return $this->successResponse(VehicleModelResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show the specified vehicle model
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
            $data = $this->vehicleModelService->find($id, $this->with);

            return $this->successResponse(new VehicleModelResource($data));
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
     * Get all vehicle models for a specific brand
     *
     * @param  string  $brand_id  The ID of the vehicle brand to filter models by
     * @return \Illuminate\Http\JsonResponse Returns collection of vehicle models for the given brand
     *
     * @throws \Exception When retrieval fails
     */
    public function getByBrandId($brand_id)
    {
        try {
            $data = $this->vehicleModelService->getByBrandId($brand_id, $this->with);

            return $this->successResponse(VehicleModelResource::collection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }
}
