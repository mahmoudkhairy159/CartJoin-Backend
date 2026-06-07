<?php

namespace Modules\HR\App\Repositories;

use Modules\HR\App\Models\Payslip;
use Prettus\Repository\Eloquent\BaseRepository;

class PayslipRepository extends BaseRepository
{
    public function model()
    {
        return Payslip::class;
    }
    /**
     * Get all payslips with filtering, relationships, and sorting
     *
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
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
    public function getAllByDriverId(int $driverId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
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
     * Get one payslip by ID with relationships and field selection
     *
     * @param int $id
     * @param array $with
     * @param array $selected
     * @param array $withCount
     * @return Payslip|null
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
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
    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    public function updateOne(array $data, $id)
    {
        $model = $this->model->findOrFail($id);
        return $model->update($data);
    }

    public function deleteOne($id)
    {
        $model = $this->model->findOrFail($id);
        if ($model->attachment) {
            $this->model->deleteFile($model->attachment);
        }
        return $model->delete();
    }





    /**
     * Get payslips count for export estimation
     */
    public function getPayslipsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }



}
