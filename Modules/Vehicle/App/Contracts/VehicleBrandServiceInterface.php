<?php

namespace Modules\Vehicle\App\Contracts;

interface VehicleBrandServiceInterface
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

    public function reorder(array $brands): bool;

    public function getByCountryId(string $country_id, array $with = []);

    /**
     * Import vehicle brands, models, and model types from an Excel/CSV file.
     * Each row creates or links brand -> model -> model type.
     *
     * @return array{job_id: string, message: string, file_path: string, file_size: string, chunk_size: int}
     */
    public function importVehicleBrandModelType(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportVehicleBrandModelType(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
