<?php

namespace Modules\Maintenance\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Maintenance\App\Concerns\ValidatesMaintenanceImportPreview;
use Modules\Maintenance\App\Contracts\GasStationInterface;
use Modules\Maintenance\App\Exports\GasStationsExport;
use Modules\Maintenance\App\Imports\GasStationsImportPreview;
use Modules\Maintenance\App\Jobs\ImportGasStationsJob;
use Modules\Maintenance\App\Repositories\GasStationRepository;

class GasStationService implements GasStationInterface
{
    use UploadFileTrait;
    use ValidatesMaintenanceImportPreview;

    protected $gasStationRepository;

    public function __construct(GasStationRepository $gasStationRepository)
    {
        $this->gasStationRepository = $gasStationRepository;
    }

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
    ) {
        $query = $this->gasStationRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Create a new service center.
     */
    public function create(array $data)
    {
        return $this->gasStationRepository->createOne($data);
    }

    /**
     * Find a service center by ID with optional relationships and selected columns.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    ) {
        return $this->gasStationRepository->getOneById($id, $with, $selected);
    }

    /**
     * Update a service center by ID.
     */
    public function update(int $id, array $data)
    {
        return $this->gasStationRepository->updateOne($data, $id);
    }

    /**
     * Delete a service center by ID.
     */
    public function delete(int $id)
    {
        return $this->gasStationRepository->deleteOne($id);
    }

    /**
     * Get gas stations by fuel type (petrol or gas).
     *
     * @param  string  $fuelType  - 'petrol' or 'gas'
     */
    public function getByFuelType(
        string $fuelType,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    ) {
        // Map fuel type string to boolean filter
        if (strtolower($fuelType) === 'petrol') {
            $filters['is_petrol'] = true;
        } elseif (strtolower($fuelType) === 'gas') {
            $filters['is_gas'] = true;
        }

        $query = $this->gasStationRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Get gas stations by status (1 or 0).
     */
    public function getByStatus(
        bool $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    ) {
        $filters['status'] = $status ? 1 : 0;

        $query = $this->gasStationRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Toggle active status for a service center.
     */
    public function toggleStatus(int $id): bool
    {
        $serviceCenter = $this->gasStationRepository->getOneById($id);

        if ($serviceCenter) {
            $newStatus = ! $serviceCenter->status;

            return $this->gasStationRepository->updateOne(['status' => $newStatus], $id);
        }

        return false;
    }

    /**
     * Import gas stations from Excel/CSV. Stores file and dispatches queued job. Links to fuel brands via fuel_brand_id.
     */
    public function importGasStations(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        $allowedMimes = ['xlsx', 'xls', 'csv'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMimes, true)) {
            throw new \InvalidArgumentException(__('maintenance::app.import.invalid_file_type'));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('maintenance::app.import.file_too_large'));
        }

        $filePath = $this->uploadFile($file, 'gas_station_imports', 'local');
        if (! $filePath) {
            throw new \RuntimeException(__('maintenance::app.import.failed_to_upload'));
        }

        $jobId = (string) Str::uuid();
        ImportGasStationsJob::dispatch($filePath, $chunkSize, $jobId, $override);

        return [
            'job_id' => $jobId,
            'message' => __('maintenance::app.import.job_dispatched'),
            'file_path' => $filePath,
            'file_size' => $this->formatBytes($file->getSize()),
            'chunk_size' => $chunkSize,
        ];
    }

    public function validateImportGasStations(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        return $this->validateMaintenanceImportPreview(
            $file,
            $chunkSize,
            'gas_station_imports',
            fn (int $cs) => new GasStationsImportPreview($cs, $override)
        );
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = (int) floor(log($bytes, 1024));

        return round($bytes / (1024 ** $i), 2).' '.($units[$i] ?? 'B');
    }

    /**
     * Export gas stations in chunks.
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {

        try {
            // Get estimated count for the export
            $estimatedCount = $this->gasStationRepository->getGasStationsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.gas_stations.no_gas_stations_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new GasStationsExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'gas_stations_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('maintenance::app.gas_stations.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Get nearby gas stations based on user's current location.
     *
     * @return mixed
     */
    public function nearbyGasStations(array $filters = [], int $limit = 10)
    {
        // Attempt to get latitude and longitude from request
        $latitude = $filters['latitude'];
        $longitude = $filters['longitude'];
        // If not provided, throw an error or return empty
        if (is_null($latitude) || is_null($longitude)) {
            return [];
        }

        // Forward to repository (assuming it handles distance calculation and sorting)
        return $this->gasStationRepository->nearbyGasStations($filters, $latitude, $longitude, $limit);
    }
}
