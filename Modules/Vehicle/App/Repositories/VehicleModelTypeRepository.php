<?php

namespace Modules\Vehicle\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Vehicle\App\Models\VehicleModelType;
use Prettus\Repository\Eloquent\BaseRepository;

class VehicleModelTypeRepository extends BaseRepository
{
    public function model()
    {
        return VehicleModelType::class;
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

        return $model->delete();
    }

}
