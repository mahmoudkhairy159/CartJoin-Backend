<?php

namespace Modules\HR\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\HR\App\Contracts\PayslipServiceInterface;
use Modules\HR\App\resources\Driver\Payslip\PayslipCollection;
use Modules\HR\App\resources\Driver\Payslip\PayslipResource;

class PayslipController extends Controller
{
    use ApiResponseTrait;



    protected $payslipService;

    protected $_config;
    protected $guard;


    /**
     * Constructor for PayslipController
     *
     * @param PayslipServiceInterface $payslipService Service for handling Payslip operations
     */
    public function __construct(PayslipServiceInterface $payslipService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->payslipService = $payslipService;
        // permissions
        $this->middleware('auth:' . $this->guard);

    }

    /**
     * Display a listing of Payslips
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of Payslips
     * @throws \Exception When something goes wrong retrieving the Payslips
     */
    public function index()
    {
        try {
            $driverId = Auth::id();
            $with = [];
            $withCount = [];
            $selected = ['id', 'driver_id', 'pay_year', 'pay_month', 'attachment', 'attachment_type','created_at','updated_at'];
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
            $data = $this->payslipService->listByDriverId($driverId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);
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
     * Show details of a specific Payslip
     *
     * @param string $id The ID of the Payslip
     * @return \Illuminate\Http\JsonResponse Returns Payslip resource
     * @throws ModelNotFoundException When Payslip not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $driverId = Auth::id();
            $with = [];
            $withCount = [];
            $selected = ['id', 'driver_id', 'pay_year', 'pay_month', 'attachment', 'attachment_type','created_at','updated_at'];
            $data = $this->payslipService->find($id, $with, $selected, withCount: $withCount);
            if(!$data)
            {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }
            if($data->driver_id != $driverId) {
            return $this->errorResponse(
                [],
                __('app.unauthorized'),
                403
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
}
