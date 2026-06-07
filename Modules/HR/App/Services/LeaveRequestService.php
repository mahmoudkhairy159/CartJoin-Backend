<?php

declare(strict_types=1);

namespace Modules\HR\App\Services;

use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\HR\App\Contracts\LeaveRequestServiceInterface;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Enums\LeaveTypeEnum;
use Modules\HR\App\Models\LeaveRequest;
use Modules\HR\App\Repositories\LeaveRequestRepository;

class LeaveRequestService implements LeaveRequestServiceInterface
{
    use UploadFileTrait;

    public function __construct(
        protected LeaveRequestRepository $leaveRequestRepository,
    ) {
        $this->model = new LeaveRequest;
    }

    protected LeaveRequest $model;

    /**
     * Get paginated list of leave requests with filtering and relationships.
     */
    public function list(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->leaveRequestRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Get paginated list of leave requests for a specific driver.
     */
    public function listByDriverId(
        int $driverId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->leaveRequestRepository
            ->getAllByDriverId($driverId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Create a new leave request.
     */
    public function create(array $data): LeaveRequest
    {
        // Handle file upload if attachment is provided
        if (request()->hasFile('attachment')) {
            $data['attachment'] = $this->uploadFile(
                request()->file('attachment'),
                LeaveRequest::FILES_DIRECTORY
            );
            $data['attachment_type'] = request()->file('attachment')->getClientOriginalExtension() === 'pdf'
                ? AttachmentTypeEnum::PDF->value
                : AttachmentTypeEnum::IMAGE->value;
        }
        $data['end_date'] = $data['end_date'] ?? $data['start_date'];

        if (isset($data['start_date']) && isset($data['end_date'])) {
            $startDate = Carbon::parse($data['start_date']);
            $endDate = Carbon::parse($data['end_date']);
            $data['total_days'] = $startDate->diffInDays($endDate) + 1;
        }

        if (isset($data['type']) && (int) $data['type'] === LeaveTypeEnum::TIME_OFF->value) {
            $data['is_half_day'] = true;
        }

        return $this->leaveRequestRepository->createOne($data);
    }

    /**
     * Find a leave request by ID with relationships.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ): ?LeaveRequest {
        return $this->leaveRequestRepository->getOneById($id, $with, $selected, $withCount);
    }

    /**
     * Update a leave request.
     */
    public function update(int $id, array $data): bool
    {
        $model = $this->model->findOrFail($id);

        // Handle file upload if new attachment is provided
        if (request()->hasFile('attachment')) {
            // Delete old attachment if exists
            if ($model->attachment) {
                $this->deleteFile($model->attachment);
            }

            $data['attachment'] = $this->uploadFile(
                request()->file('attachment'),
                LeaveRequest::FILES_DIRECTORY
            );
            $data['attachment_type'] = request()->file('attachment')->getClientOriginalExtension() === 'pdf'
                ? AttachmentTypeEnum::PDF->value
                : AttachmentTypeEnum::IMAGE->value;
        }

        // Filter out null values
        $data = array_filter($data, function ($value) {
            return $value !== null;
        });

        return $this->leaveRequestRepository->updateOne($data, $id);
    }

    /**
     * Delete a leave request.
     */
    public function delete(int $id): bool
    {
        return $this->leaveRequestRepository->deleteOne($id);
    }

    /**
     * Approve a leave request.
     */
    public function approve(int $id, int $approvedBy, ?string $hrComments = null): bool
    {
        $model = $this->model->find($id);

        if (! $model) {
            throw new ModelNotFoundException('not-found');
        }

        return DB::transaction(function () use ($model, $approvedBy, $hrComments) {
            return $model->approve($approvedBy, $hrComments);
        });
    }

    /**
     * Reject a leave request.
     */
    public function reject(int $id, int $approvedBy, ?string $hrComments = null): bool
    {
        $model = $this->model->findOrFail($id);

        return DB::transaction(function () use ($model, $approvedBy, $hrComments) {
            return $model->reject($approvedBy, $hrComments);
        });
    }

    /**
     * Get leave requests by status.
     */
    public function getByStatus(
        LeaveRequestStatusEnum $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->leaveRequestRepository
            ->getByStatus($status->value, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Get pending leave requests.
     */
    public function getPending(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->getByStatus(
            LeaveRequestStatusEnum::PENDING,
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $perPage,
            $withCount
        );
    }

    /**
     * Get approved leave requests.
     */
    public function getApproved(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->getByStatus(
            LeaveRequestStatusEnum::APPROVED,
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $perPage,
            $withCount
        );
    }

    /**
     * Get rejected leave requests.
     */
    public function getRejected(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->getByStatus(
            LeaveRequestStatusEnum::REJECTED,
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $perPage,
            $withCount
        );
    }

    /**
     * Get cancelled leave requests.
     */
    public function getCancelled(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->getByStatus(
            LeaveRequestStatusEnum::CANCELLED,
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $perPage,
            $withCount
        );
    }

    /**
     * Get leave request statistics.
     */
    public function getStatistics(array $filters = []): array
    {
        return $this->leaveRequestRepository->getStatistics($filters);
    }

    /**
     * Export leave requests.
     */
    public function exportLeaveRequests(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->leaveRequestRepository->getLeaveRequestsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('hr::app.leave_requests.no_leave_requests_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new \Modules\HR\App\Exports\LeaveRequestsExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'leave_requests_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('hr::app.leave_requests.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
