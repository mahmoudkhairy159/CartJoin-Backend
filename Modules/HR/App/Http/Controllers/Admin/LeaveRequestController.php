<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\HR\App\Contracts\LeaveRequestServiceInterface;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Http\Requests\Admin\LeaveRequest\StoreLeaveRequestRequest;
use Modules\HR\App\Http\Requests\Admin\LeaveRequest\UpdateLeaveRequestRequest;
use Modules\HR\App\resources\Admin\LeaveRequest\LeaveRequestCollection;
use Modules\HR\App\resources\Admin\LeaveRequest\LeaveRequestResource;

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
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->leaveRequestService = $leaveRequestService;

        // Middleware and permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:leave_requests.show'])->only(['index', 'indexByDriverId', 'show', 'getStatistics']);
        $this->middleware(['permission:leave_requests.create'])->only(['store']);
        $this->middleware(['permission:leave_requests.update'])->only(['update', 'approve', 'reject']);
        $this->middleware(['permission:leave_requests.destroy'])->only(['destroy']);
        $this->middleware(['permission:leave_requests.export'])->only(['exportLeaveRequests']);
    }

    /**
     * Display a listing of leave requests
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of leave requests
     *
     * @throws \Exception When something goes wrong retrieving the leave requests
     */
    public function index()
    {
        try {
            $with = ['driver', 'approver', 'createdBy', 'updatedBy'];
            $withCount = [];
            $selected = [];
            $filters = request()->all();

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->leaveRequestService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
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
     * Display a listing of leave requests for a specific driver
     *
     * @param  int  $driverId
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of leave requests
     *
     * @throws \Exception When something goes wrong retrieving the leave requests
     */
    public function indexByDriverId($driverId)
    {
        try {
            $with = ['approver', 'createdBy', 'updatedBy'];
            $withCount = [];
            $selected = [];
            $filters = request()->only([
                'search', 'status', 'requestType', 'attachmentType',
                'approvedBy', 'pending', 'approved', 'rejected', 'cancelled',
                'dateRange', 'startDateFrom', 'startDateTo', 'endDateFrom', 'endDateTo',
                'approvedBetween', 'approvedFrom', 'approvedTo', 'createdBetween', 'createdFrom',
                'createdTo', 'recentDays', 'recentWeeks', 'recentMonths', 'currentMonth',
                'currentYear', 'monthYear', 'hasAttachment', 'noAttachment', 'hasRejectionReason',
                'noRejectionReason', 'quarter', 'statuses', 'requestTypes',
            ]);

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->leaveRequestService->listByDriverId(
                (int) $driverId, $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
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
            $with = ['driver', 'approver', 'createdBy', 'updatedBy'];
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
            $data = $request->validated();
            $updated = $this->leaveRequestService->update((int) $id, $data);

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

    /**
     * Approve a leave request
     *
     * @param  string  $id  The ID of the leave request to approve
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When approval fails
     */
    public function approve($id)
    {
        try {
            $request = request();
            $rejectionReason = $request->input('hr_comments');
            $approvedBy = Auth::id();

            $approved = $this->leaveRequestService->approve((int) $id, $approvedBy, $rejectionReason);

            if (! $approved) {
                return $this->messageResponse(
                    __('hr::app.leave_requests.approval-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('hr::app.leave_requests.approved-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException || $e->getMessage() === 'not-found') {
                return $this->errorResponse(
                    [__('hr::app.not-found')],
                    __('hr::app.not-found'),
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
     * Reject a leave request
     *
     * @param  string  $id  The ID of the leave request to reject
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When rejection fails
     */
    public function reject($id)
    {
        try {
            $request = request();
            $rejectionReason = $request->input('hr_comments');
            $approvedBy = Auth::id();

            $rejected = $this->leaveRequestService->reject((int) $id, $approvedBy, $rejectionReason);

            if (! $rejected) {
                return $this->messageResponse(
                    __('hr::app.leave_requests.rejection-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('hr::app.leave_requests.rejected-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException || $e->getMessage() === 'not-found') {
                return $this->errorResponse(
                    [__('hr::app.not-found')],
                    __('hr::app.not-found'),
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
     * Get leave requests by status
     *
     * @param  string  $status  The status to filter by
     * @return \Illuminate\Http\JsonResponse Returns paginated collection
     *
     * @throws \Exception When something goes wrong
     */
    public function getByStatus($status)
    {
        try {
            $statusEnum = LeaveRequestStatusEnum::from((int) $status);

            $with = ['driver', 'approver', 'createdBy', 'updatedBy'];
            $withCount = [];
            $selected = [];

            $filters = request()->only([
                'search', 'driverId', 'requestType', 'attachmentType',
                'dateRange', 'createdBetween', 'recentDays',
            ]);

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->leaveRequestService->getByStatus(
                $statusEnum, $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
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
     * Get leave request statistics
     *
     * @return \Illuminate\Http\JsonResponse Returns statistics data
     *
     * @throws \Exception When something goes wrong
     */
    public function getStatistics()
    {
        try {
            $filters = request()->only([
                'search', 'driverId', 'requestType', 'createdBetween', 'recentDays',
            ]);

            $statistics = $this->leaveRequestService->getStatistics($filters);

            return $this->successResponse($statistics);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export leave requests to Excel file and download directly
     *
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     *
     * @throws \Exception When export fails
     */
    public function exportLeaveRequests()
    {
        try {
            $result = $this->leaveRequestService->exportLeaveRequests(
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
