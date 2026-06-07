<?php

namespace Modules\Maintenance\App\Contracts;

/**
 * Interface for interacting with Gas Stations.
 * Represents CRUD operations and queries for the "gas_stations" table.
 */
interface GasStationInterface
{
    /**
     * Get paginated list of gas stations with optional filters and relationships.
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
     * Create a new gas station.
     *
     * @return mixed
     */
    public function create(array $data);

    /**
     * Find a gas station by ID with optional relationships and selected columns.
     *
     * @return mixed
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    );

    /**
     * Update a gas station by ID.
     *
     * @return mixed
     */
    public function update(int $id, array $data);

    /**
     * Delete a gas station by ID.
     *
     * @return mixed
     */
    public function delete(int $id);

    /**
     * Get gas stations by fuel type (petrol or gas).
     * Filters by is_petrol or is_gas boolean flags.
     *
     * @param  string  $fuelType  'petrol' or 'gas'
     * @param  int  $perPage
     * @return mixed
     */
    public function getByFuelType(
        string $fuelType,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    );

    /**
     * Get gas stations by status (1 or 0).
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
     * Toggle active status for a gas station.
     */
    public function toggleStatus(int $id): bool;

    /**
     * Export gas stations in chunks.
     *
     * @return mixed
     */
    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Get nearby gas stations based on user's location.
     *
     * @param  int  $limit  The maximum number of centers to return.
     * @return mixed
     */
    public function nearbyGasStations(array $filters = [], int $limit = 10);

    /**
     * Import gas stations from Excel/CSV. Links to fuel brands. Dispatches a queued job.
     *
     * @return array{job_id: string, message: string, file_path: string, file_size: string, chunk_size: int}
     */
    public function importGasStations(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportGasStations(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
