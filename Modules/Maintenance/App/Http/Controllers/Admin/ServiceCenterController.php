<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\ServiceCenterInterface;
use Modules\Maintenance\App\Http\Requests\Admin\ServiceCenter\ImportServiceCentersRequest;
use Modules\Maintenance\App\Http\Requests\Admin\ServiceCenter\StoreServiceCenterRequest;
use Modules\Maintenance\App\Http\Requests\Admin\ServiceCenter\UpdateServiceCenterRequest;
use Modules\Maintenance\App\resources\Admin\ServiceCenter\ServiceCenterCollection;
use Modules\Maintenance\App\resources\Admin\ServiceCenter\ServiceCenterDropdownCollection;
use Modules\Maintenance\App\resources\Admin\ServiceCenter\ServiceCenterResource;

class ServiceCenterController extends Controller
{
    use ApiResponseTrait;

    protected ServiceCenterInterface $serviceCenterService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for ServiceCenterController
     */
    public function __construct(ServiceCenterInterface $serviceCenterService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->serviceCenterService = $serviceCenterService;

        // Middleware and permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:service_centers.show'])->only(['index', 'listDropdown', 'indexByServiceType', 'show']);
        $this->middleware(['permission:service_centers.create'])->only(['store', 'importServiceCenters', 'validateImportServiceCenters']);
        $this->middleware(['permission:service_centers.update'])->only(['update', 'toggleStatus']);
        $this->middleware(['permission:service_centers.destroy'])->only(['destroy']);
        $this->middleware(['permission:service_centers.export'])->only(['exportServiceCenters']);
    }

    /**
     * Display a listing of service centers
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

            $data = $this->serviceCenterService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new ServiceCenterCollection($data));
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

            $data = $this->serviceCenterService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                AdminDropdown::perPageFromIndex()
            );

            return $this->successResponse(new ServiceCenterDropdownCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display a listing of service centers by service type
     *
     * @param  string  $serviceType
     * @return \Illuminate\Http\JsonResponse
     */
    public function indexByServiceType($serviceType)
    {
        try {
            $filters = request()->all();
            $with = ['translations'];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->serviceCenterService->getByServiceType(
                $serviceType, $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new ServiceCenterCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Import service centers from Excel/CSV. Supports translated titles (title_en, title_ar).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function importServiceCenters(ImportServiceCentersRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->serviceCenterService->importServiceCenters($file, $chunkSize, $request->getOverride());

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
     * Validate service center import file without persisting (dry-run).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateImportServiceCenters(ImportServiceCentersRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->serviceCenterService->validateImportServiceCenters($file, $chunkSize, $request->getOverride());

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
     * Store a newly created service center
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreServiceCenterRequest $request)
    {
        try {
            $data = $request->all();

            $created = $this->serviceCenterService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('maintenance::app.service_centers.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.service_centers.created-successfully'),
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
     * Show details of a specific service center
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['translations'];
            $selected = [];

            $data = $this->serviceCenterService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new ServiceCenterResource($data));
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
     * Update a specific service center
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdateServiceCenterRequest $request, $id)
    {
        try {
            $data = $request->all();
            $updated = $this->serviceCenterService->update((int) $id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('maintenance::app.service_centers.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.service_centers.updated-successfully'),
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
     * Delete a specific service center
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->serviceCenterService->delete((int) $id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('maintenance::app.service_centers.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.service_centers.deleted-successfully'),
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
     * Get service centers by status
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

            $data = $this->serviceCenterService->getByStatus(
                $status, $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new ServiceCenterCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle active status for a service center
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleStatus($id)
    {
        try {
            $result = $this->serviceCenterService->toggleStatus((int) $id);

            if (! $result) {
                return $this->messageResponse(
                    __('maintenance::app.service_centers.toggle-status-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.service_centers.toggle-status-success'),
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
     * Export service centers to Excel file and download directly
     *
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function exportServiceCenters()
    {
        try {
            $result = $this->serviceCenterService->export(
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
                    $result['message'] ?? __('maintenance::app.service_centers.exported-successfully')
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
