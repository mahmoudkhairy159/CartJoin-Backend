<?php

namespace Modules\Tenant\App\Contracts;

interface TenantServiceInterface
{
    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    public function create(array $data);

    public function find(int $id, array $with = [], array $selected = [], array $withCount = []);

    public function update(int $id, array $data);

    public function delete(int $id);

    public function updateWorkingHours(int $id, array $data);

    public function updateOwners(int $id, array $data);

    public function exportTenants(array $filters = [], int $chunkSize = 1000);

    public function importTenants(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportTenants(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array;

    public function toggleStatus(int $id);
}
