<?php

declare(strict_types=1);

namespace Modules\HR\App\Repositories;

use Modules\HR\App\Models\ResignationRequest;
use Prettus\Repository\Eloquent\BaseRepository;

class ResignationRequestRepository extends BaseRepository
{
    public function model()
    {
        return ResignationRequest::class;
    }

    /**
     * Get all resignation requests with filtering, relationships, and sorting
     *
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->filter($filters);

        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (!empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get all resignation requests by driver ID with filtering, relationships, and sorting
     *
     * @param int $driverId
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAllByDriverId(
        int $driverId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->where('driver_id', $driverId)->filter($filters);

        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (!empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get one resignation request by ID with relationships and field selection
     *
     * @param int $id
     * @param array $with
     * @param array $selected
     * @param array $withCount
     * @return ResignationRequest|null
     */
    public function getOneById(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ) {
        $query = $this->model->where('id', $id);

        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (!empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query->first();
    }

    /**
     * Create a new resignation request
     *
     * @param array $data
     * @return ResignationRequest
     */
    public function createOne(array $data): ResignationRequest
    {
        return $this->model->create($data);
    }

    /**
     * Update a resignation request
     *
     * @param array $data
     * @param int $id
     * @return bool
     */
    public function updateOne(array $data, int $id): bool
    {
        $model = $this->model->findOrFail($id);
        return $model->update($data);
    }

    /**
     * Delete a resignation request
     *
     * @param int $id
     * @return bool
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
     * Get resignation requests by status
     *
     * @param int $status
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getByStatus(
        int $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->where('status', $status)->filter($filters);

        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (!empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get resignation requests count for export estimation
     *
     * @param array $filters
     * @return int
     */
    public function getResignationRequestsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (!empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    /**
     * Get resignation request statistics
     *
     * @param array $filters
     * @return array
     */
    public function getStatistics(array $filters = []): array
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (!empty($filters)) {
            $query = $this->filter($filters);
        }

        $total = $query->count();
        $pending = (clone $query)->where('status', 1)->count(); // PENDING
        $approved = (clone $query)->where('status', 2)->count(); // APPROVED
        $rejected = (clone $query)->where('status', 3)->count(); // REJECTED

        return [
            'total' => $total,
            'pending' => $pending,
            'approved' => $approved,
            'rejected' => $rejected,
            'approval_rate' => $total > 0 ? round(($approved / $total) * 100, 2) : 0,
            'rejection_rate' => $total > 0 ? round(($rejected / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Get resignation requests by date range
     *
     * @param string $startDate
     * @param string $endDate
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getByDateRange(
        string $startDate,
        string $endDate,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model
            ->whereBetween('created_at', [$startDate, $endDate])
            ->filter($filters);

        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (!empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get recent resignation requests
     *
     * @param int $days
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getRecent(
        int $days = 30,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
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
