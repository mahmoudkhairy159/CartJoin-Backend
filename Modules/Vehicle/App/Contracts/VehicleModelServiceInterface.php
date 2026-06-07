<?php

namespace Modules\Vehicle\App\Contracts;

interface VehicleModelServiceInterface
{
    public function list(array $filters, array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []);

    public function listForDropdown(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = [],
        ?int $perPage = null
    );

    public function create(array $data);

    public function find(string $id, array $with = []);

    public function update(int $id, array $data);

    public function delete(int $id);

    public function reorder(array $models): bool;

    public function getByBrandId(string $car_brand_id, array $with = []);
}
