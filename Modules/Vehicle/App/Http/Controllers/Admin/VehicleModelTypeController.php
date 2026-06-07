<?php

namespace Modules\Vehicle\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\VehicleModelTypeServiceInterface;
use Modules\Vehicle\App\Http\Requests\Admin\VehicleModelType\StoreVehicleModelTypeRequest;
use Modules\Vehicle\App\Http\Requests\Admin\VehicleModelType\UpdateVehicleModelTypeRequest;
use Modules\Vehicle\App\Http\Requests\Admin\VehicleModelType\VehicleModelTypeReorderRequest;
use Modules\Vehicle\App\resources\Admin\VehicleModelType\VehicleModelTypeDropdownCollection;
use Modules\Vehicle\App\resources\Admin\VehicleModelType\VehicleModelTypeDropdownResource;
use Modules\Vehicle\App\resources\Admin\VehicleModelType\VehicleModelTypeResource;

class VehicleModelTypeController extends Controller
{
    use ApiResponseTrait;

    protected $vehicleModelTypeService;

    protected $_config;

    protected $guard;

    protected $with = ['brand', 'model', 'createdBy', 'updatedBy', 'translations'];

    /**
     * Constructor for VehicleModelTypeController
     *
     * @param  VehicleModelTypeServiceInterface  $vehicleModelTypeService  Service for handling vehicle model type operations
     */
    public function __construct(VehicleModelTypeServiceInterface $vehicleModelTypeService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleModelTypeService = $vehicleModelTypeService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vehicle-model-types.show'])->only(['index', 'show', 'getByBrandId', 'getByModelId']);
        $this->middleware(['permission:vehicle-model-types.create'])->only(['store']);
        $this->middleware(['permission:vehicle-model-types.update'])->only(['update', 'show']);
        $this->middleware(['permission:vehicle-model-types.destroy'])->only(['destroy']);
        $this->middleware(['permission:vehicle-model-types.reorder'])->only(['reorder']);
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

    public function listDropdown()
    {
        try {
            $filters = request()->all();
            $data = $this->vehicleModelTypeService->listForDropdown($filters, [], null);

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new VehicleModelTypeDropdownCollection($data));
            }

            return $this->successResponse(VehicleModelTypeDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created vehicle model
     *
     * @param  StoreVehicleModelTypeRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When creation fails
     */
    public function store(StoreVehicleModelTypeRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();
            $created = $this->vehicleModelTypeService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_model_types.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_model_types.created-successfully'),
                true,
                201
            );
        } catch (Exception $e) {
            //    return  $this->messageResponse( $e->getMessage());
            return $this->errorResponse(
                [],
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
     * Update the specified vehicle model
     *
     * @param  UpdateVehicleModelTypeRequest  $request  The validated request data
     * @param  string  $id  The ID of the vehicle model to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function update(UpdateVehicleModelTypeRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $data['updated_by'] = auth()->guard($this->guard)->id();

            $updated = $this->vehicleModelTypeService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_model_types.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_model_types.updated-successfully'),
                true,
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
     * Soft delete a specific vehicle model
     *
     * @param  string  $id  The ID of the vehicle model to delete
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->vehicleModelTypeService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_model_types.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_model_types.deleted-successfully'),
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

    /**
     * Reorder vehicle model types
     *
     * @param  VehicleModelTypeReorderRequest  $request  Request containing ordered model type IDs and positions
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws ModelNotFoundException When model not found
     * @throws \Exception When reordering fails
     */
    public function reorder(VehicleModelTypeReorderRequest $request)
    {
        try {
            $model_types = $request->input('model_types', []);
            $this->vehicleModelTypeService->reorder($model_types);

            return $this->messageResponse(
                __('vehicle::app.vehicle_model_types.reordered-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse([$e->getMessage()], __('app.not-found'), 404);
            }

            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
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

            return $this->successResponse(VehicleModelTypeResource::collection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }
}
