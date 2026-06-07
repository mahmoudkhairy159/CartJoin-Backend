<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\OfficeInterface;
use Modules\Maintenance\App\Http\Requests\Admin\Office\ImportOfficesRequest;
use Modules\Maintenance\App\Http\Requests\Admin\Office\StoreOfficeRequest;
use Modules\Maintenance\App\Http\Requests\Admin\Office\UpdateOfficeRequest;
use Modules\Maintenance\App\resources\Admin\Office\OfficeCollection;
use Modules\Maintenance\App\resources\Admin\Office\OfficeDropdownCollection;
use Modules\Maintenance\App\resources\Admin\Office\OfficeResource;

class OfficeController extends Controller
{
    use ApiResponseTrait;

    protected OfficeInterface $officeService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for OfficeController
     */
    public function __construct(OfficeInterface $officeService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->officeService = $officeService;

        // Middleware and permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:offices.show'])->only(['index', 'listDropdown', 'show']);
        $this->middleware(['permission:offices.create'])->only(['store', 'importOffices', 'validateImportOffices']);
        $this->middleware(['permission:offices.update'])->only(['update', 'toggleStatus']);
        $this->middleware(['permission:offices.destroy'])->only(['destroy']);
        $this->middleware(['permission:offices.export'])->only(['exportOffices']);
    }

    /**
     * Display a listing of offices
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

            $data = $this->officeService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage
            );

            return $this->successResponse(new OfficeCollection($data));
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

            $data = $this->officeService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                AdminDropdown::perPageFromIndex()
            );

            return $this->successResponse(new OfficeDropdownCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created office
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreOfficeRequest $request)
    {
        try {
            $data = $request->all();

            $created = $this->officeService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('maintenance::app.offices.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.offices.created-successfully'),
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
     * Import offices from Excel/CSV file. Dispatches a queued job.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function importOffices(ImportOfficesRequest $request)
    {
        try {
            $result = $this->officeService->importOffices(
                $request->getFile(),
                $request->getChunkSize(),
                $request->getOverride()
            );

            return $this->successResponse($result, __('maintenance::app.import.job_dispatched'), 202);
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Validate office import file without persisting (dry-run).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateImportOffices(ImportOfficesRequest $request)
    {
        try {
            $result = $this->officeService->validateImportOffices(
                $request->getFile(),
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
     * Show details of a specific office
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['translations'];
            $selected = [];

            $data = $this->officeService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new OfficeResource($data));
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
     * Update a specific office
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdateOfficeRequest $request, $id)
    {
        try {
            $data = $request->all();
            $updated = $this->officeService->update((int) $id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('maintenance::app.offices.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.offices.updated-successfully'),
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
     * Delete a specific office
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->officeService->delete((int) $id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('maintenance::app.offices.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.offices.deleted-successfully'),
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
     * Get offices by status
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

            $data = $this->officeService->getByStatus(
                $status,
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                $perPage
            );

            return $this->successResponse(new OfficeCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle active status for an office
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleStatus($id)
    {
        try {
            $result = $this->officeService->toggleStatus((int) $id);

            if (! $result) {
                return $this->messageResponse(
                    __('maintenance::app.offices.toggle-status-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.offices.toggle-status-success'),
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
     * Export offices to Excel file and download directly
     *
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function exportOffices()
    {
        try {
            $result = $this->officeService->export(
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
                    $result['message'] ?? __('maintenance::app.offices.exported-successfully')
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
