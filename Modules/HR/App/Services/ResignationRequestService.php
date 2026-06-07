<?php

declare(strict_types=1);

namespace Modules\HR\App\Services;

use App\Traits\UploadFileTrait;
use Modules\HR\App\Contracts\ResignationRequestServiceInterface;
use Modules\HR\App\Models\ResignationRequest;
use Modules\HR\App\Repositories\ResignationRequestRepository;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;
use Illuminate\Support\Facades\DB;

class ResignationRequestService implements ResignationRequestServiceInterface
{
    use UploadFileTrait;

    public function __construct(
        protected ResignationRequestRepository $resignationRequestRepository,
    ) {
        $this->model = new ResignationRequest();
    }

    protected ResignationRequest $model;

    /**
     * Get paginated list of resignation requests with filtering and relationships.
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
        return $this->resignationRequestRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Get paginated list of resignation requests for a specific driver.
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
        return $this->resignationRequestRepository
            ->getAllByDriverId($driverId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Create a new resignation request.
     */
    public function create(array $data): ResignationRequest
    {
        // Handle file upload if attachment is provided
        if (request()->hasFile('attachment')) {
            $data['attachment'] = $this->uploadFile(
                request()->file('attachment'),
                ResignationRequest::FILES_DIRECTORY
            );
            $data['attachment_type'] = request()->file('attachment')->getClientOriginalExtension() === 'pdf'
                ? AttachmentTypeEnum::PDF->value
                : AttachmentTypeEnum::IMAGE->value;
        }
        return $this->resignationRequestRepository->createOne($data);
    }

    /**
     * Find a resignation request by ID with relationships.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ): ?ResignationRequest {
        return $this->resignationRequestRepository->getOneById($id, $with, $selected, $withCount);
    }

    /**
     * Update a resignation request.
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
                ResignationRequest::FILES_DIRECTORY
            );
            $data['attachment_type'] = request()->file('attachment')->getClientOriginalExtension() === 'pdf'
                ? AttachmentTypeEnum::PDF->value
                : AttachmentTypeEnum::IMAGE->value;
        }

        // Filter out null values
        $data = array_filter($data, function ($value) {
            return $value !== null;
        });

        return $this->resignationRequestRepository->updateOne($data, $id);
    }

    /**
     * Delete a resignation request.
     */
    public function delete(int $id): bool
    {
        return $this->resignationRequestRepository->deleteOne($id);
    }

    /**
     * Approve a resignation request.
     */
    public function approve(int $id, int $reviewedBy, ?string $hrComments = null): bool
    {
        $model = $this->model->findOrFail($id);



        return DB::transaction(function () use ($model, $reviewedBy, $hrComments) {
            return $model->approve($reviewedBy, $hrComments);
        });
    }

    /**
     * Reject a resignation request.
     */
    public function reject(int $id, int $reviewedBy, ?string $hrComments = null): bool
    {
        $model = $this->model->findOrFail($id);


        return DB::transaction(function () use ($model, $reviewedBy, $hrComments) {
            return $model->reject($reviewedBy, $hrComments);
        });
    }

    /**
     * Get resignation requests by status.
     */
    public function getByStatus(
        ResignationRequestStatusEnum $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->resignationRequestRepository
            ->getByStatus($status->value, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Get pending resignation requests.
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
            ResignationRequestStatusEnum::PENDING,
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
     * Get approved resignation requests.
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
            ResignationRequestStatusEnum::APPROVED,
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
     * Get rejected resignation requests.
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
            ResignationRequestStatusEnum::REJECTED,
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
     * Get resignation request statistics.
     */
    public function getStatistics(array $filters = []): array
    {
        return $this->resignationRequestRepository->getStatistics($filters);
    }



    /**
     * Export resignation requests.
     */
    public function exportResignationRequests(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->resignationRequestRepository->getResignationRequestsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('hr::app.export.no_resignation_requests_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new \Modules\HR\App\Exports\ResignationRequestsExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'resignation_requests_export_' . now()->format('Y_m_d_H_i_s') . '.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('hr::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }



    /**
     * Get resignation requests by date range.
     */
    public function getByDateRange(
        string $startDate,
        string $endDate,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->resignationRequestRepository
            ->getByDateRange($startDate, $endDate, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Get recent resignation requests.
     */
    public function getRecent(
        int $days = 30,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        return $this->resignationRequestRepository
            ->getRecent($days, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }
}