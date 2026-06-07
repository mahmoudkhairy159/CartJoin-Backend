<?php

namespace Modules\Vehicle\App\Contracts;

interface VehicleServiceInterface
{
    public function list(array $filters, array $with = [], ?string $sortBy = 'created_at', string $sortDirection = 'desc');

    public function listForDropdown(
        array $filters = [],
        array $with = [],
        ?string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        ?int $perPage = null
    );

    public function listForDropdownByContract(
        \Illuminate\Support\Collection $vehicleTypeEntries,
        array $filters = [],
        array $with = [],
        ?string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        ?int $perPage = null
    );

    public function create(array $data);

    public function find(string $id, array $with = [], array $filters = []);

    public function update(int $id, array $data);

    public function delete(int $id);

    public function reorder(array $officials): bool;

    public function exportVehicles(array $filters = [], int $chunkSize = 1000);

    public function toggleStatus(int $id): bool;

    /**
     * Import vehicles from Excel/CSV. Dispatches a queued job.
     *
     * @return array{job_id: string, message: string, file_path: string, file_size: string, chunk_size: int}
     */
    public function importVehicles(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, ?int $createdBy = null, bool $override = true): array;

    /**
    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportVehicles(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, ?int $createdBy = null, bool $override = true): array;

    /**
     * List vehicles matching the allowed vehicle model types from a contract,
     * applying per-model year range constraints alongside the standard filters.
     *
     * @param  \Illuminate\Support\Collection  $vehicleTypeEntries  Collection of objects with vehicle_model_id, year_from, year_to
     */
    public function listByContract(
        \Illuminate\Support\Collection $vehicleTypeEntries,
        array $filters = [],
        array $with = [],
        ?string $sortBy = 'created_at',
        string $sortDirection = 'desc'
    );
}
