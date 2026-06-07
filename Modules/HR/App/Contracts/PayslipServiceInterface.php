<?php

namespace Modules\HR\App\Contracts;

interface PayslipServiceInterface
{
    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);
    public function listByDriverId(int $driverId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);
    public function create(array $data);
    public function find(int $id, array $with = [], array $selected = [], array $withCount = []);
    public function update(int $id, array $data);
    public function delete(int $id);
    public function exportPayslips(array $filters = [], int $chunkSize = 1000);
}
