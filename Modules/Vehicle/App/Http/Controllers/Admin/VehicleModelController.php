<?php

namespace Modules\Vehicle\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\VehicleModelServiceInterface;
use Modules\Vehicle\App\Http\Requests\Admin\VehicleModel\StoreVehicleModelRequest;
use Modules\Vehicle\App\Http\Requests\Admin\VehicleModel\UpdateVehicleModelRequest;
use Modules\Vehicle\App\Http\Requests\Admin\VehicleModel\VehicleModelReorderRequest;
use Modules\Vehicle\App\resources\Admin\VehicleModel\VehicleModelDropdownCollection;
use Modules\Vehicle\App\resources\Admin\VehicleModel\VehicleModelDropdownResource;
use Modules\Vehicle\App\resources\Admin\VehicleModel\VehicleModelResource;

class VehicleModelController extends Controller
{
    use ApiResponseTrait;

    protected $vehicleModelService;

    protected $_config;

    protected $guard;

    protected $with = ['brand', 'country', 'createdBy', 'updatedBy', 'translations'];

    /**
     * Constructor for VehicleModelController
     *
     * @param  VehicleModelServiceInterface  $vehicleModelService  Service for handling vehicle model operations
     */
    public function __construct(VehicleModelServiceInterface $vehicleModelService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleModelService = $vehicleModelService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vehicle-models.show'])->only(['index', 'show', 'getByBrandId']);
        $this->middleware(['permission:vehicle-models.create'])->only(['store']);
        $this->middleware(['permission:vehicle-models.update'])->only(['update', 'show']);
        $this->middleware(['permission:vehicle-models.destroy'])->only(['destroy']);
        $this->middleware(['permission:vehicle-models.reorder'])->only(['reorder']);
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
            $filters = request()->all();
            $with_count = ['types'];
            $data = $this->vehicleModelService->list($filters, $this->with, [], 'order', 'asc', $with_count);

            return $this->successResponse(VehicleModelResource::collection($data));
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
            $withCount = ['types'];
            $selected = ['id', 'base_image'];
            $data = $this->vehicleModelService->listForDropdown($filters, [], $selected, 'order', 'asc', $withCount, null);

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new VehicleModelDropdownCollection($data));
            }

            return $this->successResponse(VehicleModelDropdownResource::collection($data));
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
     * @param  StoreVehicleModelRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When creation fails
     */
    public function store(StoreVehicleModelRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();
            $created = $this->vehicleModelService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_models.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_models.created-successfully'),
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

            $with = ['brand', 'country', 'createdBy', 'updatedBy', 'translations', 'images'];
            $data = $this->vehicleModelService->find($id, $with);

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
     * Update the specified vehicle model
     *
     * @param  UpdateVehicleModelRequest  $request  The validated request data
     * @param  string  $id  The ID of the vehicle model to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function update(UpdateVehicleModelRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $data['updated_by'] = auth()->guard($this->guard)->id();

            $updated = $this->vehicleModelService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_models.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_models.updated-successfully'),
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
            $deleted = $this->vehicleModelService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_models.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_models.deleted-successfully'),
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
     * Reorder vehicle models
     *
     * @param  VehicleModelReorderRequest  $request  Request containing ordered model IDs and positions
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws ModelNotFoundException When model not found
     * @throws \Exception When reordering fails
     */
    public function reorder(VehicleModelReorderRequest $request)
    {
        try {
            $models = $request->input('models', []);
            $this->vehicleModelService->reorder($models);

            return $this->messageResponse(
                __('vehicle::app.vehicle_models.reordered-successfully'),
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
            $data = $this->vehicleModelService->getByBrandId($brand_id);

            return $this->successResponse(VehicleModelResource::collection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }
}
