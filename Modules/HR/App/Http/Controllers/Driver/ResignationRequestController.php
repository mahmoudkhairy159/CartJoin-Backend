<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\HR\App\Contracts\ResignationRequestServiceInterface;
use Modules\HR\App\Http\Requests\Driver\ResignationRequest\StoreResignationRequestRequest;
use Modules\HR\App\resources\Driver\ResignationRequest\ResignationRequestCollection;
use Modules\HR\App\resources\Driver\ResignationRequest\ResignationRequestResource;

class ResignationRequestController extends Controller
{
    use ApiResponseTrait;

    protected ResignationRequestServiceInterface $resignationRequestService;
    protected $_config;
    protected $guard;

    /**
     * Constructor for ResignationRequestController
     *
     * @param ResignationRequestServiceInterface $resignationRequestService Service for handling resignation request operations
     */
    public function __construct(ResignationRequestServiceInterface $resignationRequestService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->resignationRequestService = $resignationRequestService;

        // Middleware
        $this->middleware('auth:' . $this->guard);
    }

    /**
     * Display a listing of resignation requests for the authenticated driver
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of resignation requests
     * @throws \Exception When something goes wrong retrieving the resignation requests
     */
    public function index()
    {
        try {
            $driverId = Auth::id();
            $with = [];
            $withCount = [];
            $selected = [
                'id', 'driver_id', 'last_working_day', 'reason', 'resignation_type',
                'attachment', 'attachment_type', 'status', 'hr_comments', 'reviewed_at',
                'created_at', 'updated_at'
            ];

            $filters = request()->only([
                'search', 'status', 'resignationType', 'attachmentType',
                'lastWorkingDayRange', 'lastWorkingDayFrom', 'lastWorkingDayTo',
                'createdBetween', 'createdFrom', 'createdTo', 'recentDays',
                'recentWeeks', 'recentMonths', 'currentMonth', 'currentYear',
                'hasAttachment', 'noAttachment', 'hasHrComments', 'noHrComments',
                'reviewed', 'notReviewed', 'quarter', 'statuses', 'resignationTypes'
            ]);

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->resignationRequestService->listByDriverId(
                $driverId, $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
            );

            return $this->successResponse(new ResignationRequestCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created resignation request
     *
     * @param StoreResignationRequestRequest $request The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When creation fails
     */
    public function store(StoreResignationRequestRequest $request)
    {
        try {
            $data = $request->validated();
            // Ensure the driver_id matches the authenticated driver
            $data['driver_id'] = Auth::id();

            $created = $this->resignationRequestService->create($data);

            if (!$created) {
                return $this->messageResponse(
                    __("hr::app.driver.resignation_requests.created-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.driver.resignation_requests.created-successfully"),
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
     * Show details of a specific resignation request
     *
     * @param string $id The ID of the resignation request
     * @return \Illuminate\Http\JsonResponse Returns resignation request resource
     * @throws ModelNotFoundException When resignation request not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $driverId = Auth::id();
            $with = [];
            $withCount = [];
            $selected = [];

            $data = $this->resignationRequestService->find((int) $id, $with, $selected, $withCount);

            if (!$data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            // Check if the resignation request belongs to the authenticated driver
            if ($data->driver_id != $driverId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            return $this->successResponse(new ResignationRequestResource($data));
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
