<?php

namespace Modules\Vehicle\App\Contracts;

interface VehicleModelTypeServiceInterface
{
    public function list(array $filters, array $with = []);

    public function listForDropdown(
        array $filters = [],
        array $with = [],
        ?int $perPage = null
    );

    public function create(array $data);

    public function find(string $id, array $with = []);

    public function update(int $id, array $data);

    public function delete(int $id);

    public function reorder(array $models): bool;

    public function getByModelId(string $car_model_id, array $with = []);
}
