<?php

namespace Modules\Maintenance\App\Contracts;

/**
 * Interface for interacting with Service Centers.
 * Represents CRUD operations and queries for the "service_centers" table.
 */
interface ServiceCenterInterface
{
    /**
     * Get paginated list of service centers with optional filters and relationships.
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
     * Create a new service center.
     *
     * @return mixed
     */
    public function create(array $data);

    /**
     * Find a service center by ID with optional relationships and selected columns.
     *
     * @return mixed
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    );

    /**
     * Update a service center by ID.
     *
     * @return mixed
     */
    public function update(int $id, array $data);

    /**
     * Delete a service center by ID.
     *
     * @return mixed
     */
    public function delete(int $id);

    /**
     * Get service centers by service type (periodic or critical).
     * Filters by is_periodic or is_critical boolean flags.
     *
     * @param  string  $serviceType  'periodic' or 'critical'
     * @param  int  $perPage
     * @return mixed
     */
    public function getByServiceType(
        string $serviceType,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    );

    /**
     * Get service centers by status (1 or 0).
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
     * Toggle active status for a service center.
     */
    public function toggleStatus(int $id): bool;

    /**
     * Export service centers in chunks.
     *
     * @return mixed
     */
    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Get nearby service centers based on user's location.
     *
     * @param  int  $limit  The maximum number of centers to return.
     * @return mixed
     */
    public function nearbyServiceCenters(array $filters = [], int $limit = 10);

    /**
     * Import service centers from Excel/CSV. Dispatches a queued job.
     *
     * @return array{job_id: string, message: string, file_path: string, file_size: string, chunk_size: int}
     */
    public function importServiceCenters(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportServiceCenters(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
