<?php

namespace Modules\Maintenance\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Maintenance\App\Concerns\ValidatesMaintenanceImportPreview;
use Modules\Maintenance\App\Contracts\FuelBrandInterface;
use Modules\Maintenance\App\Exports\FuelBrandsExport;
use Modules\Maintenance\App\Imports\FuelBrandsImportPreview;
use Modules\Maintenance\App\Jobs\ImportFuelBrandsJob;
use Modules\Maintenance\App\Repositories\FuelBrandRepository;

class FuelBrandService implements FuelBrandInterface
{
    use UploadFileTrait;
    use ValidatesMaintenanceImportPreview;

    protected $fuelBrandRepository;

    public function __construct(FuelBrandRepository $fuelBrandRepository)
    {
        $this->fuelBrandRepository = $fuelBrandRepository;
    }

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
    ) {
        $query = $this->fuelBrandRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Create a new fuel brand.
     */
    public function create(array $data)
    {
        return $this->fuelBrandRepository->createOne($data);
    }

    /**
     * Find a fuel brand by ID with optional relationships and selected columns.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = []
    ) {
        return $this->fuelBrandRepository->getOneById($id, $with, $selected);
    }

    /**
     * Update a fuel brand by ID.
     */
    public function update(int $id, array $data)
    {
        return $this->fuelBrandRepository->updateOne($data, $id);
    }

    /**
     * Delete a fuel brand by ID.
     */
    public function delete(int $id)
    {
        return $this->fuelBrandRepository->deleteOne($id);
    }

    /**
     * Get fuel brands by status (active/inactive).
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

        $query = $this->fuelBrandRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    /**
     * Toggle active status for a fuel brand.
     */
    public function toggleStatus(int $id): bool
    {
        $fuelBrand = $this->fuelBrandRepository->getOneById($id);

        if ($fuelBrand) {
            $newStatus = ! $fuelBrand->status;

            return $this->fuelBrandRepository->updateOne(['status' => $newStatus], $id);
        }

        return false;
    }

    /**
     * Import fuel brands from Excel/CSV. Stores file and dispatches queued job.
     */
    public function importFuelBrands(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        $allowedMimes = ['xlsx', 'xls', 'csv'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMimes, true)) {
            throw new \InvalidArgumentException(__('maintenance::app.import.invalid_file_type'));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('maintenance::app.import.file_too_large'));
        }

        $filePath = $this->uploadFile($file, 'fuel_brand_imports', 'local');
        if (! $filePath) {
            throw new \RuntimeException(__('maintenance::app.import.failed_to_upload'));
        }

        $jobId = (string) Str::uuid();
        ImportFuelBrandsJob::dispatch($filePath, $chunkSize, $jobId, $override);

        return [
            'job_id' => $jobId,
            'message' => __('maintenance::app.import.job_dispatched'),
            'file_path' => $filePath,
            'file_size' => $this->formatBytes($file->getSize()),
            'chunk_size' => $chunkSize,
        ];
    }

    public function validateImportFuelBrands(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        return $this->validateMaintenanceImportPreview(
            $file,
            $chunkSize,
            'fuel_brand_imports',
            fn (int $cs) => new FuelBrandsImportPreview($cs, $override)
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
     * Export fuel brands in chunks.
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->fuelBrandRepository->getFuelBrandsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.fuel_brands.no_fuel_brands_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new FuelBrandsExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'fuel_brands_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('maintenance::app.fuel_brands.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
