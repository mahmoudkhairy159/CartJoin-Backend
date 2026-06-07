<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\HR\App\Contracts\ResignationRequestServiceInterface;
use Modules\HR\App\Http\Requests\Admin\ResignationRequest\StoreResignationRequestRequest;
use Modules\HR\App\Http\Requests\Admin\ResignationRequest\UpdateResignationRequestRequest;
use Modules\HR\App\resources\Admin\ResignationRequest\ResignationRequestCollection;
use Modules\HR\App\resources\Admin\ResignationRequest\ResignationRequestResource;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;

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
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->resignationRequestService = $resignationRequestService;

        // Middleware and permissions
        $this->middleware('auth:' . $this->guard);
        $this->middleware(['permission:resignation_requests.show'])->only(['index', 'indexByDriverId', 'show', 'getStatistics']);
        $this->middleware(['permission:resignation_requests.create'])->only(['store']);
        $this->middleware(['permission:resignation_requests.update'])->only(['update', 'approve', 'reject']);
        $this->middleware(['permission:resignation_requests.destroy'])->only(['destroy']);
        $this->middleware(['permission:resignation_requests.export'])->only(['exportResignationRequests']);
    }

    /**
     * Display a listing of resignation requests
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of resignation requests
     * @throws \Exception When something goes wrong retrieving the resignation requests
     */
    public function index()
    {
        try {
            $with = ['driver', 'reviewedBy', 'createdBy', 'updatedBy'];
            $withCount = [];
            $selected = [];
            $filters = request()->only([
                'search', 'driverId', 'status', 'resignationType', 'attachmentType',
                'reviewedBy', 'pending', 'approved', 'rejected', 'voluntary', 'retirement',
                'endOfContract', 'lastWorkingDayRange', 'lastWorkingDayFrom', 'lastWorkingDayTo',
                'reviewedBetween', 'reviewedFrom', 'reviewedTo', 'createdBetween', 'createdFrom',
                'createdTo', 'recentDays', 'recentWeeks', 'recentMonths', 'currentMonth',
                'currentYear', 'monthYear', 'hasAttachment', 'noAttachment', 'hasHrComments',
                'noHrComments', 'reviewed', 'notReviewed', 'quarter', 'statuses',
                'resignationTypes', 'driverIds'
            ]);

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->resignationRequestService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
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
     * Display a listing of resignation requests
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of resignation requests
     * @throws \Exception When something goes wrong retrieving the resignation requests
     */
    public function indexByDriverId($driverId)
    {
        try {
            $with = [ 'reviewedBy', 'createdBy', 'updatedBy'];
            $withCount = [];
            $selected = [];
            $filters = request()->only([
                'search', 'status', 'resignationType', 'attachmentType',
                'reviewedBy', 'pending', 'approved', 'rejected', 'voluntary', 'retirement',
                'endOfContract', 'lastWorkingDayRange', 'lastWorkingDayFrom', 'lastWorkingDayTo',
                'reviewedBetween', 'reviewedFrom', 'reviewedTo', 'createdBetween', 'createdFrom',
                'createdTo', 'recentDays', 'recentWeeks', 'recentMonths', 'currentMonth',
                'currentYear', 'monthYear', 'hasAttachment', 'noAttachment', 'hasHrComments',
                'noHrComments', 'reviewed', 'notReviewed', 'quarter', 'statuses',
                'resignationTypes'
            ]);

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->resignationRequestService->listByDriverId(
                (int) $driverId, $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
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
            $created = $this->resignationRequestService->create($data);

            if (!$created) {
                return $this->messageResponse(
                    __("hr::app.admin.resignation_requests.created-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.admin.resignation_requests.created-successfully"),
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
            $with = ['driver', 'reviewedBy', 'createdBy', 'updatedBy'];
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

    /**
     * Update a specific resignation request
     *
     * @param UpdateResignationRequestRequest $request The validated request data
     * @param string $id The ID of the resignation request to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When update fails
     */
    public function update(UpdateResignationRequestRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $updated = $this->resignationRequestService->update((int) $id, $data);

            if (!$updated) {
                return $this->messageResponse(
                    __("hr::app.admin.resignation_requests.updated-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.admin.resignation_requests.updated-successfully"),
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
     * Delete a specific resignation request
     *
     * @param string $id The ID of the resignation request to delete
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->resignationRequestService->delete((int) $id);

            if (!$deleted) {
                return $this->messageResponse(
                    __("hr::app.admin.resignation_requests.deleted-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.admin.resignation_requests.deleted-successfully"),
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
     * Approve a resignation request
     *
     * @param string $id The ID of the resignation request to approve
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When approval fails
     */
    public function approve($id)
    {
        try {
            $request = request();
            $hrComments = $request->input('hr_comments');
            $reviewedBy = Auth::id();

            $approved = $this->resignationRequestService->approve((int) $id, $reviewedBy, $hrComments);

            if (!$approved) {
                return $this->messageResponse(
                    __("hr::app.admin.resignation_requests.approval-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.admin.resignation_requests.approved-successfully"),
                true,
                200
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
     * Reject a resignation request
     *
     * @param string $id The ID of the resignation request to reject
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     * @throws \Exception When rejection fails
     */
    public function reject($id)
    {
        try {
            $request = request();
            $hrComments = $request->input('hr_comments');
            $reviewedBy = Auth::id();

            $rejected = $this->resignationRequestService->reject((int) $id, $reviewedBy, $hrComments);

            if (!$rejected) {
                return $this->messageResponse(
                    __("hr::app.admin.resignation_requests.rejection-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("hr::app.admin.resignation_requests.rejected-successfully"),
                true,
                200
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
     * Get resignation requests by status
     *
     * @param string $status The status to filter by
     * @return \Illuminate\Http\JsonResponse Returns paginated collection
     * @throws \Exception When something goes wrong
     */
    public function getByStatus($status)
    {
        try {
            $statusEnum = ResignationRequestStatusEnum::from((int) $status);

            $with = ['driver', 'reviewedBy', 'createdBy', 'updatedBy'];
            $withCount = [];
            $selected = [];

            $filters = request()->only([
                'search', 'driverId', 'resignationType', 'attachmentType',
                'reviewedBy', 'lastWorkingDayRange', 'createdBetween', 'recentDays'
            ]);

            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');

            $data = $this->resignationRequestService->getByStatus(
                $statusEnum, $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount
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
     * Get resignation request statistics
     *
     * @return \Illuminate\Http\JsonResponse Returns statistics data
     * @throws \Exception When something goes wrong
     */
    public function getStatistics()
    {
        try {
            $filters = request()->only([
                'search', 'driverId', 'resignationType', 'createdBetween', 'recentDays'
            ]);

            $statistics = $this->resignationRequestService->getStatistics($filters);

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
     * Export resignation requests to Excel file and download directly
     *
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     * @throws \Exception When export fails
     */
    public function exportResignationRequests()
    {
        try {
            $result = $this->resignationRequestService->exportResignationRequests(
                request()->all(),
                1000
            );

            // If result is an array, it means there was an error
            if (is_array($result)) {
                if (!$result['success']) {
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
