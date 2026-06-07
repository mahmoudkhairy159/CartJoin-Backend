<?php

namespace Modules\Maintenance\App\Repositories;

use Modules\Maintenance\App\Models\ServiceCenter;
use Prettus\Repository\Eloquent\BaseRepository;

class ServiceCenterRepository extends BaseRepository
{
    public function model()
    {
        return ServiceCenter::class;
    }

    /**
     * Get all Service Centers with filtering, relationships, and sorting
     *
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
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get one Service Center by ID with relationships and field selection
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
     * Create a new Service Center
     */
    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    /**
     * Update a Service Center
     */
    public function updateOne(array $data, int $id): bool
    {
        $model = $this->model->findOrFail($id);

        return $model->update($data);
    }

    /**
     * Delete a Service Center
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
     * Get Service Centers by status
     *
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
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get Service Centers count for export estimation
     */
    public function getServiceCentresCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    /**
     * Get Service Centers by date range
     *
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
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get recent Service Centers
     *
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

    /**
     * Returns the nearest service centers to a specific location, limited to $limit results.
     *
     * @param  int  $limit
     * @return mixed
     */
    public function nearbyServiceCenters($filters, $latitude, $longitude, $limit = 10)
    {
        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        $filters = is_array($filters) ? $filters : [];
        $radius = $filters['radius'] ?? null;
        $limit = isset($filters['limit']) ? (int) $filters['limit'] : 20;
        unset($filters['latitude'], $filters['longitude'], $filters['radius'], $filters['limit']);

        // Haversine formula for distance calculation (in KM) using bindings to avoid SQL injection.
        $haversine = '(6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude))))';

        $query = $this->model
            ->filter($filters)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->select($this->model->getTable().'.*')
            ->selectRaw("{$haversine} AS distance", [$latitude, $longitude, $latitude])
            ->orderBy('distance', 'asc');

        if ($radius) {
            $query->having('distance', '<=', (float) $radius);
        }

        $query->limit($limit);

        return $query->get();
    }
}
