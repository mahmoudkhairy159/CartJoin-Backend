<?php

namespace Modules\HR\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\HR\App\Contracts\PayslipServiceInterface;
use Modules\HR\App\Http\Requests\Admin\Payslip\StorePayslipRequest;
use Modules\HR\App\Http\Requests\Admin\Payslip\UpdatePayslipRequest;
use Modules\HR\App\resources\Admin\Payslip\PayslipCollection;
use Modules\HR\App\resources\Admin\Payslip\PayslipResource;

class PayslipController extends Controller
{
    use ApiResponseTrait;


    protected $payslipService;

    protected $_config;
    protected $guard;

    /**
     * Constructor for PayslipController
     *
     * @param PayslipServiceInterface $payslipService Service for handling payslip operations
     */
    public function __construct(PayslipServiceInterface $payslipService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->payslipService = $payslipService;
        // permissions
        $this->middleware('auth:' . $this->guard);
        $this->middleware(['permission:payslips.show'])->only(['index', 'indexByDriverId', 'show']);
        $this->middleware(['permission:payslips.create'])->only(['store']);
        $this->middleware(['permission:payslips.update'])->only(['update']);
        $this->middleware(['permission:payslips.destroy'])->only(['destroy',]);
        $this->middleware(['permission:payslips.export'])->only(['exportPayslips']);
    }

         /**
     * Display a listing of payslips
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of payslips
     * @throws \Exception When something goes wrong retrieving the payslips
     */
    public function index()
    {
        try {
            $with = ['driver','createdBy','updatedBy'];
            $withCount = [];
            $selected = ['id', 'driver_id', 'pay_year', 'pay_month', 'attachment', 'attachment_type','created_at','updated_at','created_by_id','created_by_type','updated_by_id','updated_by_type'];
            $filters = request()->only([
                'search',
                'driverId',
                'payYear',
                'payMonth',
                'period',
                'yearRange',
                'monthRange',
                'currentYear',
                'currentMonth',
                'currentPeriod',
                'recentMonths',
                'quarter',
                'createdBetween',
            ]);
            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $data = $this->payslipService->list($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new PayslipCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }


    /**
     * Display a listing of payslips
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of payslips
     * @throws \Exception When something goes wrong retrieving the payslips
     */
    public function indexByDriverId($driverId)
    {
        try {
            $with = ['driver','createdBy','updatedBy'];
            $withCount = [];
            $selected = ['id', 'driver_id', 'pay_year', 'pay_month', 'attachment', 'attachment_type','created_at','updated_at','created_by_id','created_by_type','updated_by_id','updated_by_type'];
            $filters = request()->only([
                'search',
                'driverId',
                'payYear',
                'payMonth',
                'period',
                'yearRange',
                'monthRange',
                'currentYear',
                'currentMonth',
                'currentPeriod',
                'recentMonths',
                'quarter',
                'createdBetween',
            ]);
            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $data = $this->payslipService->listByDriverId((int) $driverId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new PayslipCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created car brand
     *
     * @param StorePayslipRequest $request The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When creation fails
     */
    public function store(StorePayslipRequest $request)
    {
        try {
            $data =  $request->validated();
            $created = $this->payslipService->create($data);

            if (!$created) {
                return $this->messageResponse(
                    __("hr::app.admin.payslips.created-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.admin.payslips.created-successfully"),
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
     * Show details of a specific payslip
     *
     * @param string $id The ID of the payslip
     * @return \Illuminate\Http\JsonResponse Returns payslip resource
     * @throws ModelNotFoundException When payslip not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $with = ['driver','createdBy','updatedBy'];
            $withCount = [];
            $selected = ['id', 'driver_id', 'pay_year', 'pay_month', 'attachment', 'attachment_type','created_at','updated_at','created_by_id','created_by_type','updated_by_id','updated_by_type'];
            $data = $this->payslipService->find((int) $id, $with, $selected, withCount: $withCount);
            if(!$data)
            {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }
            return $this->successResponse(new PayslipResource($data));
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
     * Update a specific payslip
     *
     * @param UpdatePayslipRequest $request The validated request data
     * @param string $id The ID of the payslip to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When update fails
     */
    public function update(UpdatePayslipRequest $request, $id)
    {
        try {
            $data =  $request->validated();

            $updated = $this->payslipService->update((int) $id, $data);

            if (!$updated) {
                return $this->messageResponse(
                    __("hr::app.admin.payslips.updated-failed"),
                    false,
                    400
                );
            }
            return $this->messageResponse(
                __("hr::app.admin.payslips.updated-successfully"),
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
     * Soft delete a specific payslip
     *
     * @param string $id The ID of the payslip to delete
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->payslipService->delete($id);

            if (!$deleted) {
                return $this->messageResponse(
                    __("hr::app.admin.payslips.deleted-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.admin.payslips.deleted-successfully"),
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
     * Export payslips to Excel file and download directly.
     */
    public function exportPayslips()
    {
        try {
            $result = $this->payslipService->exportPayslips(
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


}
