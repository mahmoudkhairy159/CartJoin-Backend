<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\CarWashInterface;
use Modules\Maintenance\App\Http\Requests\Admin\CarWash\ImportCarWashesRequest;
use Modules\Maintenance\App\Http\Requests\Admin\CarWash\StoreCarWashRequest;
use Modules\Maintenance\App\Http\Requests\Admin\CarWash\UpdateCarWashRequest;
use Modules\Maintenance\App\resources\Admin\CarWash\CarWashCollection;
use Modules\Maintenance\App\resources\Admin\CarWash\CarWashDropdownCollection;
use Modules\Maintenance\App\resources\Admin\CarWash\CarWashResource;

class CarWashController extends Controller
{
    use ApiResponseTrait;

    protected CarWashInterface $carWashService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for CarWashController
     */
    public function __construct(CarWashInterface $carWashService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->carWashService = $carWashService;

        // Middleware and permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:car_washes.show'])->only(['index', 'listDropdown', 'show']);
        $this->middleware(['permission:car_washes.create'])->only(['store', 'importCarWashes', 'validateImportCarWashes']);
        $this->middleware(['permission:car_washes.update'])->only(['update', 'toggleStatus']);
        $this->middleware(['permission:car_washes.destroy'])->only(['destroy']);
        $this->middleware(['permission:car_washes.export'])->only(['exportCarWashes']);
    }

    /**
     * Import car washes from Excel/CSV. Supports translated titles (title_en, title_ar).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function importCarWashes(ImportCarWashesRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->carWashService->importCarWashes($file, $chunkSize, $request->getOverride());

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
     * Validate car wash import file without persisting (dry-run).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateImportCarWashes(ImportCarWashesRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $result = $this->carWashService->validateImportCarWashes($file, $chunkSize, $request->getOverride());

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
     * Display a listing of car washes
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $with = [];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->carWashService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new CarWashCollection($data));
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

            $data = $this->carWashService->list(
                $filters,
                $with,
                $selected,
                $sortBy,
                $sortDirection,
                AdminDropdown::perPageFromIndex()
            );

            return $this->successResponse(new CarWashDropdownCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created car wash
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreCarWashRequest $request)
    {
        try {
            $data = $request->all();

            $created = $this->carWashService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('maintenance::app.car_washes.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.car_washes.created-successfully'),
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
     * Show details of a specific car wash
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['translations'];
            $selected = [];

            $data = $this->carWashService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new CarWashResource($data));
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
     * Update a specific car wash
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdateCarWashRequest $request, $id)
    {
        try {
            $data = $request->all();
            $updated = $this->carWashService->update((int) $id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('maintenance::app.car_washes.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.car_washes.updated-successfully'),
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
     * Delete a specific car wash
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->carWashService->delete((int) $id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('maintenance::app.car_washes.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.car_washes.deleted-successfully'),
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
     * Get car washes by status
     *
     * @param  bool  $status
     * @return \Illuminate\Http\JsonResponse
     */
    public function getByStatus($status)
    {
        try {
            $filters = request()->all();
            $with = [];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $status = filter_var($status, FILTER_VALIDATE_BOOLEAN);

            $data = $this->carWashService->getByStatus(
                $status, $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new CarWashCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle active status for a car wash
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleStatus($id)
    {
        try {
            $result = $this->carWashService->toggleStatus((int) $id);

            if (! $result) {
                return $this->messageResponse(
                    __('maintenance::app.car_washes.toggle-status-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('maintenance::app.car_washes.toggle-status-success'),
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
     * Export car washes to Excel file and download directly
     *
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function exportCarWashes()
    {
        try {
            $result = $this->carWashService->export(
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
                    $result['message'] ?? __('maintenance::app.car_washes.exported-successfully')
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
