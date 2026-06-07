<?php

namespace Modules\Maintenance\App\Contracts;

/**
 * Interface for interacting with Offices.
 * Represents CRUD operations and queries for the "offices" table.
 */
interface OfficeInterface
{
    /**
     * Get paginated list of offices with optional filters and relationships.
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
     * Create a new office.
     *
     * @return mixed
     */
    public function create(array $data);

    /**
     * Find an office by ID with optional relationships and selected columns.
     *
     * @return mixed
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    );

    /**
     * Update an office by ID.
     *
     * @return mixed
     */
    public function update(int $id, array $data);

    /**
     * Delete an office by ID.
     *
     * @return mixed
     */
    public function delete(int $id);

    /**
     * Get offices by status (1 or 0).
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
     * Toggle active status for an office.
     */
    public function toggleStatus(int $id): bool;

    /**
     * Export offices in chunks.
     *
     * @return mixed
     */
    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Get nearby offices based on user's location.
     *
     * @param  int  $limit  The maximum number of offices to return.
     * @return mixed
     */
    public function nearbyOffices(array $filters = [], int $limit = 10);

    /**
     * Import offices from an uploaded file (Excel/CSV). Dispatches a queued job.
     *
     * @return array{job_id: string, message: string, file_path: string, file_size: string, chunk_size: int}
     */
    public function importOffices(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportOffices(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
