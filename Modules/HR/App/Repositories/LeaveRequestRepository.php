<?php

declare(strict_types=1);

namespace Modules\HR\App\Repositories;

use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Models\LeaveRequest;
use Prettus\Repository\Eloquent\BaseRepository;

class LeaveRequestRepository extends BaseRepository
{
    public function model()
    {
        return LeaveRequest::class;
    }

    /**
     * Get all leave requests with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->filter($filters);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    /**
     * Get all leave requests by driver ID with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAllByDriverId(
        int $driverId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->where('driver_id', $driverId)->filter($filters);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    /**
     * Get one leave request by ID with relationships and field selection
     *
     * @return LeaveRequest|null
     */
    public function getOneById(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ) {
        $query = $this->model->where('id', $id);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query->first();
    }

    /**
     * Create a new leave request
     */
    public function createOne(array $data): LeaveRequest
    {
        return $this->model->create($data);
    }

    /**
     * Update a leave request
     */
    public function updateOne(array $data, int $id): bool
    {
        $model = $this->model->findOrFail($id);

        return $model->update($data);
    }

    /**
     * Delete a leave request
     */
    public function deleteOne(int $id): bool
    {
        $model = $this->model->findOrFail($id);

        // Delete attachment file if exists
        if ($model->attachment) {
            $model->deleteFile($model->attachment);
        }

        return $model->delete();
    }

    /**
     * Get leave requests by status
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getByStatus(
        int $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->where('status', $status)->filter($filters);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    /**
     * Get leave requests count for export estimation
     */
    public function getLeaveRequestsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    /**
     * Get leave request statistics
     */
    public function getStatistics(array $filters = []): array
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        $total = $query->count();
        $pending = (clone $query)->where('status', LeaveRequestStatusEnum::PENDING->value)->count();
        $approved = (clone $query)->where('status', LeaveRequestStatusEnum::APPROVED->value)->count();
        $rejected = (clone $query)->where('status', LeaveRequestStatusEnum::REJECTED->value)->count();
        $cancelled = (clone $query)->where('status', LeaveRequestStatusEnum::CANCELLED->value)->count();

        return [
            'total' => $total,
            'pending' => $pending,
            'approved' => $approved,
            'rejected' => $rejected,
            'cancelled' => $cancelled,
            'approval_rate' => $total > 0 ? round(($approved / $total) * 100, 2) : 0,
            'rejection_rate' => $total > 0 ? round(($rejected / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Get leave requests by date range
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getByDateRange(
        string $startDate,
        string $endDate,
        array $filters = [],
        array $with = [],
        array $selected = [],
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model
            ->whereBetween('created_at', [$startDate, $endDate])
            ->filter($filters);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    /**
     * Get recent leave requests
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getRecent(
        int $days = 30,
        array $filters = [],
        array $with = [],
        array $selected = [],
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $startDate = now()->subDays($days);

        return $this->getByDateRange(
            $startDate->toDateString(),
            now()->toDateString(),
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $withCount
        );
    }
}
