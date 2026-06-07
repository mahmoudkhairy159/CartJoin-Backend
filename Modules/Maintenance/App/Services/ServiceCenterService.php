<?php

namespace Modules\Maintenance\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Maintenance\App\Concerns\ValidatesMaintenanceImportPreview;
use Modules\Maintenance\App\Contracts\ServiceCenterInterface;
use Modules\Maintenance\App\Exports\ServiceCentersExport;
use Modules\Maintenance\App\Imports\ServiceCentersImportPreview;
use Modules\Maintenance\App\Jobs\ImportServiceCentersJob;
use Modules\Maintenance\App\Repositories\ServiceCenterRepository;

class ServiceCenterService implements ServiceCenterInterface
{
    use UploadFileTrait;
    use ValidatesMaintenanceImportPreview;

    protected $serviceCenterRepository;

    public function __construct(ServiceCenterRepository $serviceCenterRepository)
    {
        $this->serviceCenterRepository = $serviceCenterRepository;
    }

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
    ) {
        $query = $this->serviceCenterRepository->getAll(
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
        return $this->serviceCenterRepository->createOne($data);
    }

    /**
     * Find a service center by ID with optional relationships and selected columns.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    ) {
        return $this->serviceCenterRepository->getOneById($id, $with, $selected);
    }

    /**
     * Update a service center by ID.
     */
    public function update(int $id, array $data)
    {
        return $this->serviceCenterRepository->updateOne($data, $id);
    }

    /**
     * Delete a service center by ID.
     */
    public function delete(int $id)
    {
        return $this->serviceCenterRepository->deleteOne($id);
    }

    /**
     * Get service centers by service type (periodic or critical).
     *
     * @param  string  $serviceType  - 'periodic' or 'critical'
     */
    public function getByServiceType(
        string $serviceType,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    ) {
        // Map service type string to boolean filter
        if (strtolower($serviceType) === 'periodic') {
            $filters['is_periodic'] = true;
        } elseif (strtolower($serviceType) === 'critical') {
            $filters['is_critical'] = true;
        }

        $query = $this->serviceCenterRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Get service centers by status (1 or 0).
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

        $query = $this->serviceCenterRepository->getAll(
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
        $serviceCenter = $this->serviceCenterRepository->getOneById($id);

        if ($serviceCenter) {
            $newStatus = ! $serviceCenter->status;

            return $this->serviceCenterRepository->updateOne(['status' => $newStatus], $id);
        }

        return false;
    }

    /**
     * Import service centers from Excel/CSV. Stores file and dispatches queued job.
     */
    public function importServiceCenters(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        $allowedMimes = ['xlsx', 'xls', 'csv'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMimes, true)) {
            throw new \InvalidArgumentException(__('maintenance::app.import.invalid_file_type'));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('maintenance::app.import.file_too_large'));
        }

        $filePath = $this->uploadFile($file, 'service_center_imports', 'local');
        if (! $filePath) {
            throw new \RuntimeException(__('maintenance::app.import.failed_to_upload'));
        }

        $jobId = (string) Str::uuid();
        ImportServiceCentersJob::dispatch($filePath, $chunkSize, $jobId, $override);

        return [
            'job_id' => $jobId,
            'message' => __('maintenance::app.import.job_dispatched'),
            'file_path' => $filePath,
            'file_size' => $this->formatBytes($file->getSize()),
            'chunk_size' => $chunkSize,
        ];
    }

    public function validateImportServiceCenters(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        return $this->validateMaintenanceImportPreview(
            $file,
            $chunkSize,
            'service_center_imports',
            fn (int $cs) => new ServiceCentersImportPreview($cs, $override)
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
     * Export service centers in chunks.
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {

        try {
            // Get estimated count for the export
            $estimatedCount = $this->serviceCenterRepository->getServiceCentresCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.service_centers.no_service_centers_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new ServiceCentersExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'service_centers_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('maintenance::app.service_centers.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Get nearby service centers based on user's current location.
     *
     * @return mixed
     */
    public function nearbyServiceCenters(array $filters = [], int $limit = 10)
    {
        // Attempt to get latitude and longitude from request
        $latitude = $filters['latitude'];
        $longitude = $filters['longitude'];
        // If not provided, throw an error or return empty
        if (is_null($latitude) || is_null($longitude)) {
            return [];
        }

        // Forward to repository (assuming it handles distance calculation and sorting)
        return $this->serviceCenterRepository->nearbyServiceCenters($filters, $latitude, $longitude, $limit);
    }
}
