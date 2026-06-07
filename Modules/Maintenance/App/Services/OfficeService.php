<?php

namespace Modules\Maintenance\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Maintenance\App\Concerns\ValidatesMaintenanceImportPreview;
use Modules\Maintenance\App\Contracts\OfficeInterface;
use Modules\Maintenance\App\Exports\OfficesExport;
use Modules\Maintenance\App\Imports\OfficesImportPreview;
use Modules\Maintenance\App\Jobs\ImportOfficesJob;
use Modules\Maintenance\App\Repositories\OfficeRepository;

class OfficeService implements OfficeInterface
{
    use UploadFileTrait;
    use ValidatesMaintenanceImportPreview;

    protected $officeRepository;

    public function __construct(OfficeRepository $officeRepository)
    {
        $this->officeRepository = $officeRepository;
    }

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
    ) {
        $query = $this->officeRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Create a new office.
     */
    public function create(array $data)
    {
        return $this->officeRepository->createOne($data);
    }

    /**
     * Find an office by ID with optional relationships and selected columns.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    ) {
        return $this->officeRepository->getOneById($id, $with, $selected);
    }

    /**
     * Update an office by ID.
     */
    public function update(int $id, array $data)
    {
        return $this->officeRepository->updateOne($data, $id);
    }

    /**
     * Delete an office by ID.
     */
    public function delete(int $id)
    {
        return $this->officeRepository->deleteOne($id);
    }

    /**
     * Get offices by status (1 or 0).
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

        $query = $this->officeRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Toggle active status for an office.
     */
    public function toggleStatus(int $id): bool
    {
        $office = $this->officeRepository->getOneById($id);

        if ($office) {
            $newStatus = ! $office->status;

            return $this->officeRepository->updateOne(['status' => $newStatus], $id);
        }

        return false;
    }

    /**
     * Export offices in chunks.
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->officeRepository->getOfficesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.offices.no_offices_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new OfficesExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'offices_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('maintenance::app.offices.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Get nearby offices based on user's current location.
     *
     * @return mixed
     */
    public function nearbyOffices(array $filters = [], int $limit = 10)
    {
        // Attempt to get latitude and longitude from request
        $latitude = $filters['latitude'];
        $longitude = $filters['longitude'];
        // If not provided, throw an error or return empty
        if (is_null($latitude) || is_null($longitude)) {
            return [];
        }

        // Forward to repository (assuming it handles distance calculation and sorting)
        return $this->officeRepository->nearbyOffices($filters, $latitude, $longitude, $limit);
    }

    /**
     * Import offices from an uploaded file. Dispatches ImportOfficesJob.
     */
    public function importOffices(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        $allowedMimes = ['xlsx', 'xls', 'csv'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMimes, true)) {
            throw new \InvalidArgumentException(__('maintenance::app.import.invalid_file_type'));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('maintenance::app.import.file_too_large'));
        }

        $filePath = $this->uploadFile($file, 'office_imports', 'local');
        if (! $filePath) {
            throw new \RuntimeException(__('maintenance::app.import.failed_to_upload'));
        }

        $jobId = (string) Str::uuid();
        ImportOfficesJob::dispatch($filePath, $chunkSize, $jobId, $override);

        return [
            'job_id' => $jobId,
            'message' => __('maintenance::app.import.job_dispatched'),
            'file_path' => $filePath,
            'file_size' => $this->formatBytes($file->getSize()),
            'chunk_size' => $chunkSize,
        ];
    }

    public function validateImportOffices(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        return $this->validateMaintenanceImportPreview(
            $file,
            $chunkSize,
            'office_imports',
            fn (int $cs) => new OfficesImportPreview($cs, $override)
        );
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = (int) floor(log($bytes, 1024));
        $i = min($i, count($units) - 1);

        return round($bytes / (1024 ** $i), 2).' '.$units[$i];
    }
}
