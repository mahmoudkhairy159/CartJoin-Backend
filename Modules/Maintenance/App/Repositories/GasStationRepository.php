<?php

namespace Modules\Maintenance\App\Repositories;

use Modules\Maintenance\App\Models\GasStation;
use Prettus\Repository\Eloquent\BaseRepository;

class GasStationRepository extends BaseRepository
{
    public function model()
    {
        return GasStation::class;
    }

    /**
     * Get all gas stations with filtering, relationships, and sorting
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
     * Get one gas station by ID with relationships and field selection
     *
     * @return GasStation|null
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
     * Create a new gas station
     */
    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    /**
     * Update a gas station
     */
    public function updateOne(array $data, int $id): bool
    {
        $model = $this->model->findOrFail($id);

        return $model->update($data);
    }

    /**
     * Delete a gas station
     */
    public function deleteOne(int $id): bool
    {
        $model = $this->model->findOrFail($id);

        // Delete attachment file if exists (if your GasStation model uses attachments)
        if ($model->attachment) {
            $model->deleteFile($model->attachment);
        }

        return $model->delete();
    }

    /**
     * Get gas stations by status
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
     * Get gas stations count for export estimation
     */
    public function getGasStationsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    /**
     * Get gas stations by date range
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
     * Get recent gas stations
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
     * Returns the nearest gas stations to a specific location, limited to $limit results.
     *
     * @param  int  $limit
     * @return \Illuminate\Support\Collection
     */
    public function nearbyGasStations($filters, $latitude, $longitude, $limit = 10)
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
