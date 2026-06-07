<?php

namespace Modules\Maintenance\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Maintenance\App\Concerns\ValidatesMaintenanceImportPreview;
use Modules\Maintenance\App\Contracts\CarWashInterface;
use Modules\Maintenance\App\Exports\CarWashesExport;
use Modules\Maintenance\App\Imports\CarWashesImportPreview;
use Modules\Maintenance\App\Jobs\ImportCarWashesJob;
use Modules\Maintenance\App\Repositories\CarWashRepository;

class CarWashService implements CarWashInterface
{
    use UploadFileTrait;
    use ValidatesMaintenanceImportPreview;

    protected $carWashRepository;

    public function __construct(CarWashRepository $carWashRepository)
    {
        $this->carWashRepository = $carWashRepository;
    }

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
    ) {
        $query = $this->carWashRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Create a new car wash.
     */
    public function create(array $data)
    {
        return $this->carWashRepository->createOne($data);
    }

    /**
     * Find a car wash by ID with optional relationships and selected columns.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    ) {
        return $this->carWashRepository->getOneById($id, $with, $selected);
    }

    /**
     * Update a car wash by ID.
     */
    public function update(int $id, array $data)
    {
        return $this->carWashRepository->updateOne($data, $id);
    }

    /**
     * Delete a car wash by ID.
     */
    public function delete(int $id)
    {
        return $this->carWashRepository->deleteOne($id);
    }

    /**
     * Get car washes by status (1 or 0).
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

        $query = $this->carWashRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Toggle active status for a car wash.
     */
    public function toggleStatus(int $id): bool
    {
        $carWash = $this->carWashRepository->getOneById($id);

        if ($carWash) {
            $newStatus = ! $carWash->status;

            return $this->carWashRepository->updateOne(['status' => $newStatus], $id);
        }

        return false;
    }

    /**
     * Import car washes from Excel/CSV. Stores file and dispatches queued job.
     */
    public function importCarWashes(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        $allowedMimes = ['xlsx', 'xls', 'csv'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMimes, true)) {
            throw new \InvalidArgumentException(__('maintenance::app.import.invalid_file_type'));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('maintenance::app.import.file_too_large'));
        }

        $filePath = $this->uploadFile($file, 'car_wash_imports', 'local');
        if (! $filePath) {
            throw new \RuntimeException(__('maintenance::app.import.failed_to_upload'));
        }

        $jobId = (string) Str::uuid();
        ImportCarWashesJob::dispatch($filePath, $chunkSize, $jobId, $override);

        return [
            'job_id' => $jobId,
            'message' => __('maintenance::app.import.job_dispatched'),
            'file_path' => $filePath,
            'file_size' => $this->formatBytes($file->getSize()),
            'chunk_size' => $chunkSize,
        ];
    }

    /**
     * Validate car wash import file without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportCarWashes(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        return $this->validateMaintenanceImportPreview(
            $file,
            $chunkSize,
            'car_wash_imports',
            fn (int $cs) => new CarWashesImportPreview($cs, $override)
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
     * Export car washes in chunks.
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->carWashRepository->getCarWashesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.car_washes.no_car_washes_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new CarWashesExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'car_washes_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('maintenance::app.car_washes.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Get nearby car washes based on user's current location.
     *
     * @return mixed
     */
    public function nearbyCarWashes(array $filters = [], int $limit = 10)
    {
        // Attempt to get latitude and longitude from request
        $latitude = $filters['latitude'];
        $longitude = $filters['longitude'];
        // If not provided, throw an error or return empty
        if (is_null($latitude) || is_null($longitude)) {
            return [];
        }

        // Forward to repository (assuming it handles distance calculation and sorting)
        return $this->carWashRepository->nearbyCarWashes($filters, $latitude, $longitude, $limit);
    }
}
