<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Repositories;

use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteStatusEnum;
use Modules\Maintenance\App\Models\ServiceRoute;
use Modules\Maintenance\App\Traits\ResolvesRouteImageUploadsTrait;
use Prettus\Repository\Eloquent\BaseRepository;

class ServiceRouteRepository extends BaseRepository
{
    use ResolvesRouteImageUploadsTrait;

    /** @var array<int, string> */
    private const IMAGE_FIELDS = [
        'start_odometer_image',
        'end_odometer_image',
        'fuel_receipt_image',
        'gas_pump_image',
    ];

    public function model()
    {
        return ServiceRoute::class;
    }

    /**
     * Build base query with filters, relations, select, sorting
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

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get all service routes for a driver
     */
    public function getAllForDriver(
        int $driverId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->where('driver_id', $driverId)
            ->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find one by id with optional relations, select and counts
     */
    public function getOneById(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ) {
        $query = $this->model->where('id', $id);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query->first();
    }

    public function getOneByIdForDriver(
        int $id,
        int $driverId,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ) {
        $query = $this->model->where('id', $id)->where('driver_id', $driverId);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query->first();
    }

    public function createOne(array $data)
    {
        $imageData = $this->extractRouteImageFields($data, self::IMAGE_FIELDS);
        $model = $this->model->create($data);
        $this->persistRouteImageFields($model, $imageData, self::IMAGE_FIELDS, ServiceRoute::FILES_DIRECTORY);

        return $model->fresh();
    }

    public function updateOne(array $data, int $id)
    {
        $model = $this->model->findOrFail($id);

        $this->applyRouteImageFields($data, $model, self::IMAGE_FIELDS, ServiceRoute::FILES_DIRECTORY);

        $model->fill($data);
        $model->save();

        return $model;
    }

    /**
     * Cancel a service route (set status to CANCELLED)
     */
    public function cancelOne(int $id)
    {
        $model = $this->model->findOrFail($id);
        $model->status = ServiceRouteStatusEnum::CANCELLED->value;
        $model->save();

        return $model;
    }

    public function deleteOne(int $id)
    {
        $model = $this->model->findOrFail($id);

        foreach (self::IMAGE_FIELDS as $field) {
            if ($model->$field) {
                $this->deleteFile($model->$field);
            }
        }

        return (bool) $model->delete();
    }

    public function getServiceRoutesCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $query->filter($filters);
        }

        return $query->count();
    }
}
