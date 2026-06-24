<?php

namespace Modules\Tenant\App\Contracts;

interface TenantBranchServiceInterface
{
    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    public function create(array $data);

    public function find(int $id, array $with = [], array $selected = [], array $withCount = []);

    public function update(int $id, array $data);

    public function delete(int $id);

    public function exportTenantBranches(array $filters = [], int $chunkSize = 1000);
}
