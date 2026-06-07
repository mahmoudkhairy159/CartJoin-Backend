<?php

namespace Modules\Vehicle\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Vehicle\App\Models\VehicleModel;
use Prettus\Repository\Eloquent\BaseRepository;

class VehicleModelRepository extends BaseRepository
{
    public function model()
    {
        return VehicleModel::class;
    }

    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters);

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if (! empty($sortBy)) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('order', 'asc');
        }

        return $query->get();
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

        if ($model->base_image) {
            $this->model->deleteFile($model->base_image);
        }

        return $model->delete();
    }


}
