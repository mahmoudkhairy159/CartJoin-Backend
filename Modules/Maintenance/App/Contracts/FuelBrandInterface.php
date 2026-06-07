<?php

namespace Modules\Maintenance\App\Contracts;

/**
 * Interface for interacting with Fuel Brands.
 * Represents CRUD operations and queries for the "fuel_brands" table.
 */
interface FuelBrandInterface
{
    /**
     * Get paginated list of fuel brands with optional filters and relationships.
     */
    public function list(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    );

    /**
     * Create a new fuel brand.
     *
     * @return mixed
     */
    public function create(array $data);

    /**
     * Find a fuel brand by ID with optional relationships and selected columns.
     *
     * @return mixed
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    );

    /**
     * Update a fuel brand by ID.
     *
     * @return mixed
     */
    public function update(int $id, array $data);

    /**
     * Delete a fuel brand by ID.
     *
     * @return mixed
     */
    public function delete(int $id);

    /**
     * Get fuel brands by status (active/inactive).
     *
     * @param  bool  $status  true for active (1), false for inactive (0)
     * @param  int  $perPage
     * @return mixed
     */
    public function getByStatus(
        bool $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    );

    /**
     * Toggle active status for a fuel brand.
     */
    public function toggleStatus(int $id): bool;

    /**
     * Export fuel brands in chunks.
     *
     * @return mixed
     */
    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Import fuel brands from Excel/CSV. Dispatches a queued job.
     *
     * @return array{job_id: string, message: string, file_path: string, file_size: string, chunk_size: int}
     */
    public function importFuelBrands(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportFuelBrands(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
