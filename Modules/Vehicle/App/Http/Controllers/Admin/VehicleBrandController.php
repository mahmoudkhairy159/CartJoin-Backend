<?php

namespace Modules\Vehicle\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\VehicleBrandServiceInterface;
use Modules\Vehicle\App\Http\Requests\Admin\Brand\StoreVehicleBrandRequest;
use Modules\Vehicle\App\Http\Requests\Admin\Brand\UpdateVehicleBrandRequest;
use Modules\Vehicle\App\Http\Requests\Admin\Brand\VehicleBrandReorderRequest;
use Modules\Vehicle\App\Http\Requests\Admin\ImportVehicleBrandModelTypeRequest;
use Modules\Vehicle\App\resources\Admin\Brand\VehicleBrandDropdownCollection;
use Modules\Vehicle\App\resources\Admin\Brand\VehicleBrandDropdownResource;
use Modules\Vehicle\App\resources\Admin\Brand\VehicleBrandResource;
use Modules\Vehicle\App\resources\Admin\Brand\VehicleBrandTreeResource;

class VehicleBrandController extends Controller
{
    use ApiResponseTrait;

    protected $vehicleBrandService;

    protected $_config;

    protected $guard;

    protected $with = ['country', 'createdBy', 'updatedBy', 'translations'];

    /**
     * Constructor for VehicleBrandController
     *
     * @param  VehicleBrandServiceInterface  $vehicleBrandService  Service for handling vehicle brand operations
     */
    public function __construct(VehicleBrandServiceInterface $vehicleBrandService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleBrandService = $vehicleBrandService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vehicle-brands.show'])->only(['index', 'show']);
        $this->middleware(['permission:vehicle-brands.create'])->only(['store', 'importVehicleBrandModelType', 'validateImportVehicleBrandModelType']);
        $this->middleware(['permission:vehicle-brands.update'])->only(['update', 'show']);
        $this->middleware(['permission:vehicle-brands.destroy'])->only(['destroy']);
        $this->middleware(['permission:vehicle-brands.reorder'])->only(['reorder']);
    }

    /**
     * Display a listing of vehicle brands
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of vehicle brands
     *
     * @throws \Exception When something goes wrong retrieving the brands
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $with_count = ['models'];
            $data = $this->vehicleBrandService->list($filters, $this->with, [], 'order', 'asc', $with_count);

            return $this->successResponse(VehicleBrandResource::collection($data));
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
            $withCount = ['models'];
            $selected = ['id', 'logo_white'];
            $data = $this->vehicleBrandService->listForDropdown($filters, [], $selected, 'order', 'asc', $withCount, null);

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new VehicleBrandDropdownCollection($data));
            }

            return $this->successResponse(VehicleBrandDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created vehicle brand
     *
     * @param  StoreVehicleBrandRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When creation fails
     */
    public function store(StoreVehicleBrandRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();
            $created = $this->vehicleBrandService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_brands.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_brands.created-successfully'),
                true,
                201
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
     * Show details of a specific vehicle brand
     *
     * @param  string  $id  The ID of the vehicle brand
     * @return \Illuminate\Http\JsonResponse Returns vehicle brand resource
     *
     * @throws ModelNotFoundException When brand not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $data = $this->vehicleBrandService->find($id, $this->with);

            return $this->successResponse(new VehicleBrandResource($data));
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
     * Update a specific vehicle brand
     *
     * @param  UpdateVehicleBrandRequest  $request  The validated request data
     * @param  string  $id  The ID of the vehicle brand to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function update(UpdateVehicleBrandRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $data['updated_by'] = auth()->guard($this->guard)->id();

            $updated = $this->vehicleBrandService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_brands.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_brands.updated-successfully'),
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
     * Soft delete a specific vehicle brand
     *
     * @param  string  $id  The ID of the vehicle brand to delete
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->vehicleBrandService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('vehicle::app.vehicle_brands.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicle_brands.deleted-successfully'),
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
     * Import vehicle brands, models, and model types from Excel/CSV.
     * Each row: brand_title, model_title, model_type_title (optional: country_id, status, order).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function importVehicleBrandModelType(ImportVehicleBrandModelTypeRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->vehicleBrandService->importVehicleBrandModelType($file, $chunkSize, $request->getOverride());

            return $this->successResponse($result, 202);
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        } catch (\RuntimeException $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 500);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * Validate brand/model/type import without persisting (dry-run).
     */
    public function validateImportVehicleBrandModelType(ImportVehicleBrandModelTypeRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->vehicleBrandService->validateImportVehicleBrandModelType($file, $chunkSize, $request->getOverride());

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
            );
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * Reorder vehicle brands
     *
     * @param  VehicleBrandReorderRequest  $request  Request containing ordered brand IDs and positions
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When reordering fails
     */
    public function reorder(VehicleBrandReorderRequest $request)
    {
        try {
            $brands = $request->input('brands', []);
            $this->vehicleBrandService->reorder($brands);

            return $this->messageResponse(
                __('vehicle::app.vehicle_brands.reordered-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * Get all vehicle brands for a specific country
     *
     * @param  string  $country_id  The ID of the country to filter brands by
     * @return \Illuminate\Http\JsonResponse Returns collection of vehicle brands for the given country
     *
     * @throws \Exception When retrieval fails
     */
    public function getByCountryId($country_id)
    {
        try {
            $data = $this->vehicleBrandService->getByCountryId($country_id, $this->with);

            return $this->successResponse(VehicleBrandResource::collection($data));

        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * get one or all brands with models an type
     *
     * @param  int  $id  The ID of the vehicle brand
     * @return \Illuminate\Http\JsonResponse Returns vehicle brand resource
     *
     * @throws ModelNotFoundException When brand not found
     * @throws \Exception When something else goes wrong
     */
    public function getFullBrandsTree(?int $id = null)
    {
        try {
            $data = $id
                    ? new VehicleBrandTreeResource($this->vehicleBrandService->find($id, ['models', 'models.types']))
                    : VehicleBrandTreeResource::collection($this->vehicleBrandService->list(request()->all(), ['models', 'models.types']));

            return $this->successResponse($data);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.not-found'),
                404
            );
        } catch (\Throwable $e) {
            // Catch any other unexpected error
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
