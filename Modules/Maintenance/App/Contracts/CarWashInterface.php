<?php

namespace Modules\Maintenance\App\Contracts;

/**
 * Interface for interacting with Car Washes.
 * Represents CRUD operations and queries for the "car_washes" table.
 */
interface CarWashInterface
{
    /**
     * Get paginated list of car washes with optional filters and relationships.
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
     * Create a new car wash.
     *
     * @return mixed
     */
    public function create(array $data);

    /**
     * Find a car wash by ID with optional relationships and selected columns.
     *
     * @return mixed
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    );

    /**
     * Update a car wash by ID.
     *
     * @return mixed
     */
    public function update(int $id, array $data);

    /**
     * Delete a car wash by ID.
     *
     * @return mixed
     */
    public function delete(int $id);

    /**
     * Get car washes by status (1 or 0).
     *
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
     * Toggle active status for a car wash.
     */
    public function toggleStatus(int $id): bool;

    /**
     * Export car washes in chunks.
     *
     * @return mixed
     */
    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Get nearby car washes based on user's location.
     *
     * @param  int  $limit  The maximum number of car washes to return.
     * @return mixed
     */
    public function nearbyCarWashes(array $filters = [], int $limit = 10);

    /**
     * Import car washes from Excel/CSV. Dispatches a queued job.
     *
     * @return array{job_id: string, message: string, file_path: string, file_size: string, chunk_size: int}
     */
    public function importCarWashes(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * Validate car wash import file without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportCarWashes(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
