<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

interface TenantContractServiceInterface
{
    public function list(array $filters = [], array $with = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15);

    public function find(int $id, array $with = []);

    public function create(array $data);

    public function update(int $id, array $data);

    public function delete(int $id);

    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15);
}
