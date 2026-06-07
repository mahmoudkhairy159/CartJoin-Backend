<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\GasStationInterface;
use Modules\Maintenance\App\Http\Requests\Admin\GasStation\ImportGasStationsRequest;
use Modules\Maintenance\App\Http\Requests\Admin\GasStation\StoreGasStationRequest;
use Modules\Maintenance\App\Http\Requests\Admin\GasStation\UpdateGasStationRequest;
use Modules\Maintenance\App\resources\Admin\GasStation\GasStationCollection;
use Modules\Maintenance\App\resources\Admin\GasStation\GasStationDropdownCollection;
use Modules\Maintenance\App\resources\Admin\GasStation\GasStationResource;

class GasStationController extends Controller
{
    use ApiResponseTrait;

    protected GasStationInterface $gasStationService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for GasStationController
     */
    public function __construct(GasStationInterface $gasStationService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->gasStationService = $gasStationService;

        // Middleware and permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:gas_stations.show'])->only(['index', 'listDropdown', 'indexByfuelType', 'show']);
        $this->middleware(['permission:gas_stations.create'])->only(['store', 'importGasStations', 'validateImportGasStations']);
        $this->middleware(['permission:gas_stations.update'])->only(['update', 'toggleStatus']);
        $this->middleware(['permission:gas_stations.destroy'])->only(['destroy']);
        $this->middleware(['permission:gas_stations.export'])->only(['exportGasStations']);
    }

    /**
     * Import gas stations from Excel/CSV. Supports translated titles and links to fuel brands (fuel_brand_id).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function importGasStations(ImportGasStationsRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->gasStationService->importGasStations($file, $chunkSize, $request->getOverride());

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
     * Validate gas station import file without persisting (dry-run).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateImportGasStations(ImportGasStationsRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->gasStationService->validateImportGasStations($file, $chunkSize, $request->getOverride());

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
     * Display a listing of gas stations
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $with = ['fuelBrand'];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->gasStationService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage
            );

            return $this->successResponse(new GasStationCollection($data));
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

            $data = $this->gasStationService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                AdminDropdown::perPageFromIndex()
            );

            return $this->successResponse(new GasStationDropdownCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display a listing of gas stations by fuel type
     *
     * @param  string  $fuelType
     * @return \Illuminate\Http\JsonResponse
     */
    public function indexByfuelType($fuelType)
    {
        try {
            $filters = request()->all();
            $with = ['fuelBrand'];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->gasStationService->getByFuelType(
                $fuelType,
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage
            );

            return $this->successResponse(new GasStationCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created gas station
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreGasStationRequest $request)
    {
        try {
            $data = $request->all();

            $created = $this->gasStationService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('maintenance::app.gas_stations.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.gas_stations.created-successfully'),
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
     * Show details of a specific gas station
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['translations', 'fuelBrand'];
            $selected = [];

            $data = $this->gasStationService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new GasStationResource($data));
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
     * Update a specific gas station
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdateGasStationRequest $request, $id)
    {
        try {
            $data = $request->all();
            $updated = $this->gasStationService->update((int) $id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('maintenance::app.gas_stations.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.gas_stations.updated-successfully'),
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
     * Delete a specific gas station
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->gasStationService->delete((int) $id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('maintenance::app.gas_stations.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.gas_stations.deleted-successfully'),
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
     * Get gas stations by status
     *
     * @param  bool  $status
     * @return \Illuminate\Http\JsonResponse
     */
    public function getByStatus($status)
    {
        try {
            $filters = request()->all();
            $with = ['fuelBrand'];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $status = filter_var($status, FILTER_VALIDATE_BOOLEAN);

            $data = $this->gasStationService->getByStatus(
                $status,
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage
            );

            return $this->successResponse(new GasStationCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle active status for a gas station
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleStatus($id)
    {
        try {
            $result = $this->gasStationService->toggleStatus((int) $id);

            if (! $result) {
                return $this->messageResponse(
                    __('maintenance::app.gas_stations.toggle-status-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.gas_stations.toggle-status-success'),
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
     * Export gas stations to Excel file and download directly
     *
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function exportGasStations()
    {
        try {
            $result = $this->gasStationService->export(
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
                    $result['message'] ?? __('maintenance::app.gas_stations.exported-successfully')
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
