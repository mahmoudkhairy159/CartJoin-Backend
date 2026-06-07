<?php

namespace Modules\Vehicle\App\Services;

use App\Support\AdminDropdown;
use App\Traits\UploadFileTrait;
use Modules\Vehicle\App\Contracts\VehicleModelTypeServiceInterface;
use Modules\Vehicle\App\Models\VehicleModelType;
use Modules\Vehicle\App\Repositories\VehicleModelTypeRepository;

class VehicleModelTypeService implements VehicleModelTypeServiceInterface
{
    use UploadFileTrait;

    protected $vehicleModelTypeRepository;

    protected $model;

    public function __construct(VehicleModelTypeRepository $vehicleModelTypeRepository)
    {
        $this->vehicleModelTypeRepository = $vehicleModelTypeRepository;
        $this->model = new VehicleModelType;
    }

    public function list(array $filters, array $with = [])
    {
        return $this->vehicleModelTypeRepository
            ->with($with)
            ->filter($filters)
            ->orderBy('order', 'asc')
            // ->paginate(config('app.pagination.per_page'));
            ->get();
    }

    public function listForDropdown(
        array $filters = [],
        array $with = [],
        ?int $perPage = null
    ) {
        $query = $this->model
            ->filter($filters)
            ->orderBy('order', 'asc');

        if (! empty($with)) {
            $query->with($with);
        }

        return AdminDropdown::resolve($query, $perPage);
    }

    public function create(array $data)
    {
        return $this->vehicleModelTypeRepository->createOne($data);
    }

    public function find(string $id, array $with = [])
    {
        return $this->vehicleModelTypeRepository->with($with)->find($id);
    }

    public function update(int $id, array $data)
    {
        return $this->vehicleModelTypeRepository->updateOne($data, $id);
    }

    public function delete(int $id)
    {
        return $this->vehicleModelTypeRepository->deleteOne($id);
    }

    public function reorder(array $types): bool
    {
        foreach ($types as $type) {
            $this->vehicleModelTypeRepository->updateOne(['order' => $type['order'], 'status' => $type['status']], $type['id']);
        }

        return true;
    }

    public function getByModelId(string $vehicle_model_id, array $with = [])
    {
        return $this->vehicleModelTypeRepository
            ->with($with)
            ->filter(['vehicleModel' => $vehicle_model_id])
            ->orderBy('order', 'asc')
            // ->paginate(config('app.pagination.per_page'));
            ->get();
    }
}
