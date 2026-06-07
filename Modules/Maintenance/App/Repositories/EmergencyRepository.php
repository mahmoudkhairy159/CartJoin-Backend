<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Repositories;

use App\Traits\UploadFileTrait;
use Modules\Maintenance\App\Models\Emergency;
use Prettus\Repository\Eloquent\BaseRepository;

class EmergencyRepository extends BaseRepository
{
    use UploadFileTrait;

    public function model()
    {
        return Emergency::class;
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

    /**
     * Find by emergency code
     */
    public function findByCode(string $code)
    {
        return $this->model->where('emergency_code', $code)->first();
    }

    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    public function updateOne(array $data, int $id)
    {
        $model = $this->model->findOrFail($id);
        $model->fill($data);
        $model->save();

        return $model;
    }

    public function deleteOne(int $id)
    {
        $model = $this->model->findOrFail($id);

        if ($model->attachment) {
            $this->deleteFile($model->attachment);
        }

        return (bool) $model->delete();
    }

    /**
     * Generate unique emergency code
     */
    public function generateEmergencyCode(): string
    {
        $prefix = 'EMG';
        $timestamp = now()->format('YmdHis');
        $random = strtoupper(substr(md5(uniqid('emg_', true)), 0, 6));

        $code = $prefix.'-'.$timestamp.'-'.$random;

        // Ensure uniqueness
        $counter = 1;
        while ($this->findByCode($code)) {
            $code = $prefix.'-'.$timestamp.'-'.strtoupper(substr(md5(uniqid('emg_', true)), 0, 6)).'-'.$counter;
            $counter++;
        }

        return $code;
    }

    public function getEmergenciesCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $query->filter($filters);
        }

        return $query->count();
    }
}
