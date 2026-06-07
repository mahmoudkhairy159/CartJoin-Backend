<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\HR\App\Contracts\LeaveRequestServiceInterface;
use Modules\HR\App\Http\Requests\Driver\LeaveRequest\StoreLeaveRequestRequest;
use Modules\HR\App\Http\Requests\Driver\LeaveRequest\UpdateLeaveRequestRequest;
use Modules\HR\App\resources\Driver\LeaveRequest\LeaveRequestCollection;
use Modules\HR\App\resources\Driver\LeaveRequest\LeaveRequestResource;

class LeaveRequestController extends Controller
{
    use ApiResponseTrait;

    protected LeaveRequestServiceInterface $leaveRequestService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for LeaveRequestController
     *
     * @param  LeaveRequestServiceInterface  $leaveRequestService  Service for handling leave request operations
     */
    public function __construct(LeaveRequestServiceInterface $leaveRequestService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->leaveRequestService = $leaveRequestService;

        // Middleware
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Display a listing of leave requests for the authenticated driver
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of leave requests
     *
     * @throws \Exception When something goes wrong retrieving the leave requests
     */
    public function index()
    {
        try {
            $driverId = Auth::id();
            $with = [];
            $withCount = [];
            $selected = [
                'id', 'driver_id', 'request_type', 'start_date', 'end_date',
                'start_time', 'end_time', 'is_half_day', 'total_days', 'reason',
                'status', 'attachment', 'attachment_type', 'hr_comments',
                'approved_at', 'created_at', 'updated_at', 'type',
            ];

            $filters = request()->only([
                'search', 'status', 'requestType', 'attachmentType',
                'dateRange', 'startDateFrom', 'startDateTo', 'endDateFrom', 'endDateTo',
                'createdBetween', 'createdFrom', 'createdTo', 'recentDays',
                'recentWeeks', 'recentMonths', 'currentMonth', 'currentYear',
                'hasAttachment', 'noAttachment', 'hasRejectionReason', 'noRejectionReason',
                'quarter', 'statuses', 'requestTypes',
            ]);

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->leaveRequestService->listByDriverId(
                $driverId, $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
            );

            return $this->successResponse(new LeaveRequestCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created leave request
     *
     * @param  StoreLeaveRequestRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When creation fails
     */
    public function store(StoreLeaveRequestRequest $request)
    {
        try {
            $data = $request->validated();
            // Ensure the driver_id matches the authenticated driver
            $data['driver_id'] = Auth::id();

            $created = $this->leaveRequestService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('hr::app.leave_requests.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('hr::app.leave_requests.created-successfully'),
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
     * Show details of a specific leave request
     *
     * @param  string  $id  The ID of the leave request
     * @return \Illuminate\Http\JsonResponse Returns leave request resource
     *
     * @throws ModelNotFoundException When leave request not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $driverId = Auth::id();
            $with = [];
            $withCount = [];
            $selected = [];

            $data = $this->leaveRequestService->find((int) $id, $with, $selected, $withCount);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            // Check if the leave request belongs to the authenticated driver
            if ($data->driver_id != $driverId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            return $this->successResponse(new LeaveRequestResource($data));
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
     * Update a specific leave request
     *
     * @param  UpdateLeaveRequestRequest  $request  The validated request data
     * @param  string  $id  The ID of the leave request to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function update(UpdateLeaveRequestRequest $request, $id)
    {
        try {
            $driverId = Auth::id();

            // Check if the leave request belongs to the authenticated driver
            $data = $this->leaveRequestService->find((int) $id);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($data->driver_id != $driverId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $updateData = $request->validated();
            $updated = $this->leaveRequestService->update((int) $id, $updateData);

            if (! $updated) {
                return $this->messageResponse(
                    __('hr::app.leave_requests.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('hr::app.leave_requests.updated-successfully'),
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
     * Delete a specific leave request
     *
     * @param  string  $id  The ID of the leave request to delete
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $driverId = Auth::id();

            // Check if the leave request belongs to the authenticated driver
            $data = $this->leaveRequestService->find((int) $id);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($data->driver_id != $driverId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $deleted = $this->leaveRequestService->delete((int) $id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('hr::app.leave_requests.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('hr::app.leave_requests.deleted-successfully'),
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
}
