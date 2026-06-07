<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\FuelBrandInterface;
use Modules\Maintenance\App\Http\Requests\Admin\FuelBrand\ImportFuelBrandsRequest;
use Modules\Maintenance\App\Http\Requests\Admin\FuelBrand\StoreFuelBrandRequest;
use Modules\Maintenance\App\Http\Requests\Admin\FuelBrand\UpdateFuelBrandRequest;
use Modules\Maintenance\App\resources\Admin\FuelBrand\FuelBrandCollection;
use Modules\Maintenance\App\resources\Admin\FuelBrand\FuelBrandDropdownCollection;
use Modules\Maintenance\App\resources\Admin\FuelBrand\FuelBrandResource;

class FuelBrandController extends Controller
{
    use ApiResponseTrait;

    protected FuelBrandInterface $fuelBrandService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for FuelBrandController
     */
    public function __construct(FuelBrandInterface $fuelBrandService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->fuelBrandService = $fuelBrandService;

        // Middleware and permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:fuel_brands.show'])->only(['index', 'listDropdown', 'getByStatus', 'show']);
        $this->middleware(['permission:fuel_brands.create'])->only(['store', 'importFuelBrands', 'validateImportFuelBrands']);
        $this->middleware(['permission:fuel_brands.update'])->only(['update', 'toggleStatus']);
        $this->middleware(['permission:fuel_brands.destroy'])->only(['destroy']);
        $this->middleware(['permission:fuel_brands.export'])->only(['exportFuelBrands']);
    }

    /**
     * Import fuel brands from Excel/CSV. Supports translated title and description (title_en, title_ar, etc.).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function importFuelBrands(ImportFuelBrandsRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->fuelBrandService->importFuelBrands($file, $chunkSize, $request->getOverride());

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
     * Validate fuel brand import file without persisting (dry-run).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateImportFuelBrands(ImportFuelBrandsRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->fuelBrandService->validateImportFuelBrands($file, $chunkSize, $request->getOverride());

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
     * Display a listing of fuel brands
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $with = ['translations'];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->fuelBrandService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage
            );

            return $this->successResponse(new FuelBrandCollection($data));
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
            $with = [];
            $selected = ['id'];
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->fuelBrandService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                AdminDropdown::perPageFromIndex()
            );

            return $this->successResponse(new FuelBrandDropdownCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created fuel brand
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreFuelBrandRequest $request)
    {
        try {
            $data = $request->all();

            $created = $this->fuelBrandService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('maintenance::app.fuel_brands.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.fuel_brands.created-successfully'),
                true,
                201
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
     * Show details of a specific fuel brand
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['translations'];
            $selected = [];

            $data = $this->fuelBrandService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new FuelBrandResource($data));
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
     * Update a specific fuel brand
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdateFuelBrandRequest $request, $id)
    {
        try {
            $data = $request->all();
            $updated = $this->fuelBrandService->update((int) $id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('maintenance::app.fuel_brands.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.fuel_brands.updated-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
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
     * Delete a specific fuel brand
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->fuelBrandService->delete((int) $id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('maintenance::app.fuel_brands.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.fuel_brands.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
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
     * Get fuel brands by status
     *
     * @param  bool  $status
     * @return \Illuminate\Http\JsonResponse
     */
    public function getByStatus($status)
    {
        try {
            $filters = request()->all();
            $with = ['translations'];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $status = filter_var($status, FILTER_VALIDATE_BOOLEAN);

            $data = $this->fuelBrandService->getByStatus(
                $status,
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage
            );

            return $this->successResponse(new FuelBrandCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle active status for a fuel brand
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleStatus($id)
    {
        try {
            $result = $this->fuelBrandService->toggleStatus((int) $id);

            if (! $result) {
                return $this->messageResponse(
                    __('maintenance::app.fuel_brands.toggle-status-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.fuel_brands.toggle-status-success'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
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
     * Export fuel brands to Excel file and download directly
     *
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function exportFuelBrands()
    {
        try {
            $result = $this->fuelBrandService->export(
                request()->all(),
                1000
            );

            // If result is an array, it means error or data
            if (is_array($result)) {
                if (isset($result['success']) && ! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'] ?? [],
                    $result['message'] ?? __('maintenance::app.fuel_brands.exported-successfully')
                );
            }

            // Otherwise, return the file download response
            return $result;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
