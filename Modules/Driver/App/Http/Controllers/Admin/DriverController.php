<?php

namespace Modules\Driver\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Enums\DriverLicenseClass;
use Modules\Driver\App\Enums\DriverLicensePlateType;
use Modules\Driver\App\Http\Requests\Admin\Driver\ImportDriversRequest;
use Modules\Driver\App\Http\Requests\Admin\Driver\StoreDriverRequest;
use Modules\Driver\App\Http\Requests\Admin\Driver\UpdateDriverRequest;
use Modules\Driver\App\resources\Admin\Driver\DriverDropdownCollection;
use Modules\Driver\App\resources\Admin\Driver\DriverDropdownResource;
use Modules\Driver\App\resources\Admin\Driver\DriverResource;
use Modules\Driver\App\resources\Admin\Driver\ShortDriverCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DriverController extends Controller
{
    use ApiResponseTrait;

    protected $_config;

    protected $guard;

    public function __construct(
        protected DriverServiceInterface $driverService,
    ) {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:drivers.show'])->only(['index', 'show']);
        $this->middleware(['permission:drivers.create'])->only(['store', 'importDrivers', 'validateImportDrivers']);
        $this->middleware(['permission:drivers.update'])->only(['show', 'update',  'toggleStatus', 'restoreDriverAccount']);
        $this->middleware(['permission:drivers.destroy'])->only(['destroy']);
        $this->middleware(['permission:drivers.export'])->only(['exportDrivers']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $with = [
                'vehicle' => function ($query) {
                    $query->select('id', 'base_image', 'vehicle_brand_id', 'vehicle_model_id', 'vehicle_model_type_id', 'year', 'plate_number', 'driver_id')
                        ->with([
                            'vehicleBrand' => function ($q) {
                                $q->select('id');
                            },
                            'vehicleModel' => function ($q) {
                                $q->select('id');
                            },
                            'vehicleModelType' => function ($q) {
                                $q->select('id');
                            },
                        ]);
                },
                'license' => function ($query) {
                    $query->select('id', 'plate_type', 'license_class', 'driver_id');
                },
            ];
            $withCount = [];
            $selected = [];
            $filters = request()->all();

            // Search field validation
            if (isset($filters['search'])) {
                $search = $filters['search'];
                // Maximum 100 characters
                if (mb_strlen($search) > 100) {
                    return $this->errorResponse(
                        [],
                        __('driver::app.validation.search_query_too_long'),
                        422
                    );
                }
            }
            // Define allowed filter values
            $allowedLicenseClasses = DriverLicenseClass::values(); // Example classes, adjust as per your enums
            $allowedPlateTypes = DriverLicensePlateType::values(); // Example types, adjust as per your enums

            // Validate license_class filter
            if (isset($filters['license_class']) && ! in_array((int) $filters['license_class'], $allowedLicenseClasses, true)) {
                return $this->invalidFilterResponse();
            }

            // Validate plate_type filter (assuming single value, adjust if array allowed)
            if (isset($filters['plate_type']) && ! in_array($filters['plate_type'], $allowedPlateTypes, true)) {
                return $this->invalidFilterResponse();
            }

            // Validate page number
            $page = request()->get('page');
            if (isset($page) && (! is_numeric($page) || (int) $page < 1)) {
                return $this->errorResponse(
                    [],
                    __('driver::app.validation.invalid_page_number'),
                    422
                );
            }

            $perPage = request()->get('per_page', 15);

            // handle sort
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');
            $data = $this->driverService->getAllDrivers(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage,
                $withCount
            );

            return $this->successResponse(new ShortDriverCollection($data));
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
            $with = [];
            $withCount = [];
            $selected = ['id', 'name', 'image'];
            $filters = request()->all();
            $perPage = AdminDropdown::perPageFromRequestDefault(15);
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');
            $data = $this->driverService->getAllDrivers(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage,
                $withCount
            );

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new DriverDropdownCollection($data));
            }

            return $this->successResponse(DriverDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function store(StoreDriverRequest $request)
    {
        try {
            $data = $request->validated();
            $created = $this->driverService->create($data);

            if ($created) {
                return $this->messageResponse(
                    __('driver::app.drivers.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('driver::app.drivers.created-failed'),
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

    public function show($id)
    {
        try {
            $with = ['profile', 'license',    'vehicle' => function ($query) {
                $query->with([
                    'vehicleBrand' => function ($q) {
                        $q->select('id');
                    },
                    'vehicleModel' => function ($q) {
                        $q->select('id');
                    },
                    'vehicleModelType' => function ($q) {
                        $q->select('id');
                    },
                ]);
            },
            ];
            $withCount = [];
            $selected = [];
            $data = $this->driverService->findDriver($id, $with, $selected, withCount: $withCount);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new DriverResource($data));
        } catch (Exception $e) {

            if ($e instanceof \ErrorException && str_contains($e->getMessage(), 'Attempt to read property "id" on null')) {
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

    public function update(UpdateDriverRequest $request, $id)
    {
        try {
            $this->driverService->find($id);

            $data = $request->validated();
            $updated = $this->driverService->update($data, $id);

            if ($updated) {
                return $this->messageResponse(
                    __('driver::app.drivers.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('driver::app.drivers.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {

            // If the driver is not found, return a 404 error response
            if ($e instanceof NotFoundHttpException) {
                return $this->driverNotFoundResponse();
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function toggleStatus($id)
    {
        try {
            $data = $this->driverService->toggleDriverStatus($id);

            return $this->successResponse(new DriverResource($data), 'Driver Updated Successfully');
        } catch (Exception $e) {
            // If the driver is not found, return a 404 error response
            if ($e instanceof NotFoundHttpException) {
                return $this->driverNotFoundResponse();
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->driverService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('driver::app.drivers.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('driver::app.drivers.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {

            if ($e instanceof NotFoundHttpException) {
                return $this->driverNotFoundResponse();
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export drivers to Excel file and download directly.
     */
    public function exportDrivers()
    {
        try {
            $result = $this->driverService->exportDrivers(
                request()->all(),
                1000
            );

            // If result is an array, it means there was an error
            if (is_array($result)) {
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
            }

            // If result is not an array, it's the file download response
            return $result;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Import drivers from Excel file.
     */
    public function importDrivers(ImportDriversRequest $request)
    {
        try {
            $result = $this->driverService->importDrivers(
                $request->file('file'),
                $request->getChunkSize(),
                $request->getOverride()
            );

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

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Validate drivers import file without persisting (dry-run).
     */
    public function validateImportDrivers(ImportDriversRequest $request)
    {
        try {
            $result = $this->driverService->validateDriversImport(
                $request->file('file'),
                $request->getChunkSize(),
                $request->getOverride()
            );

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
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Restore driver account.
     */
    public function restoreDriverAccount($id)
    {
        try {
            $restored = $this->driverService->restoreDriverAccount((int) $id);

            if (! $restored) {
                return $this->messageResponse(
                    __('driver::app.drivers.restored-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('driver::app.drivers.restored-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof NotFoundHttpException) {
                return $this->driverNotFoundResponse();
            }

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    private function invalidFilterResponse()
    {
        return $this->errorResponse([], __('driver::app.validation.invalid_filter_selection'), 422);
    }

    private function driverNotFoundResponse()
    {
        return $this->errorResponse([], __('driver::app.not_found'), 404);
    }
}
