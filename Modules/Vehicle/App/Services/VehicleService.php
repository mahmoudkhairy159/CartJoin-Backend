<?php

namespace Modules\Vehicle\App\Services;

use App\Support\AdminDropdown;
use App\Support\ImportPreviewResponse;
use App\Traits\HandlesImageAttachmentsTrait;
use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Vehicle\App\Contracts\VehicleServiceInterface;
use Modules\Vehicle\App\Enums\VehicleStatusEnum;
use Modules\Vehicle\App\Imports\VehiclesImportPreview;
use Modules\Vehicle\App\Jobs\ImportVehiclesJob;
use Modules\Vehicle\App\Models\Vehicle;
use Modules\Vehicle\App\Repositories\VehicleRepository;

class VehicleService implements VehicleServiceInterface
{
    use HandlesImageAttachmentsTrait, UploadFileTrait;

    protected $model;

    public function __construct(
        protected VehicleRepository $vehicleRepository,
    ) {}

    public function list(array $filters, array $with = [], ?string $sortBy = 'created_at', string $sortDirection = 'desc')
    {
        return $this->vehicleRepository
            ->with($with)
            ->filter($filters)
            ->orderBy($sortBy, $sortDirection)
            ->paginate(config('app.pagination.per_page'));
    }

    public function listForDropdown(
        array $filters = [],
        array $with = [],
        ?string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        ?int $perPage = null
    ) {
        $query = $this->vehicleRepository
            ->with($with)
            ->filter($filters)
            ->orderBy($sortBy, $sortDirection);

        return AdminDropdown::resolve($query, $perPage ?? AdminDropdown::perPageFromConfig());
    }

    public function create(array $data)
    {
        try {
            DB::beginTransaction();

            // Create vehicle official
            $vehicle = $this->vehicleRepository->create($data);

            // Handle base image
            if (isset($data['base_image'])) {
                $this->handleUploadBaseImage($vehicle, $data['base_image'], false);
            }

            if (isset($data['images']) && is_array($data['images'])) {
                if ($this->isPresignedImagesPayload($data['images'])) {
                    $this->handlePresignedImages($vehicle, $data['images'], $data['created_by']);
                } else {
                    $this->handleUploadImages($vehicle, $data['images'], $data['created_by']);
                }
            }

            // Handle special options
            if (isset($data['special_options']) && is_array($data['special_options'])) {
                $vehicle->specialOptions()->sync($data['special_options']);
            }

            // Handle attributes
            // $this->handleSyncAttributes($vehicle, $data['attributes']);
            DB::commit();

            return $vehicle;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function find(string $id, array $with = [], array $filters = [])
    {
        return $this->vehicleRepository
            ->filter($filters)
            ->with($with)->findOrFail($id);
    }

    public function update(int $id, array $data)
    {
        try {
            DB::beginTransaction();

            // Update vehicle official
            $vehicle = $this->vehicleRepository->findOrFail($id);

            $vehicle->update($data);

            // Handle base image
            if (isset($data['base_image'])) {
                $this->handleUploadBaseImage($vehicle, $data['base_image'], true);
            }
            if (isset($data['images']) && is_array($data['images'])) {
                if ($this->isPresignedImagesPayload($data['images'])) {
                    $this->handlePresignedImages($vehicle, $data['images'], $data['updated_by']);
                } else {
                    $this->handleUploadImages($vehicle, $data['images'], $data['updated_by']);
                }
            }

            // Handle deleted images
            if (isset($data['deleted_images']) && is_array($data['deleted_images'])) {
                $this->handleDeletedImages($vehicle, $data['deleted_images']);
            }

            // Handle special options
            if (isset($data['special_options'])) {
                $vehicle->specialOptions()->sync($data['special_options'] ?? []);
            }

            DB::commit();

            return $vehicle;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function delete(int $id)
    {

        return $this->vehicleRepository->deleteOne($id);

    }

    /**
     * Handle upload base image
     *
     * @param  string  $image
     */
    private function handleUploadBaseImage(Vehicle $vehicle, mixed $image, bool $deleteOldOne = false): void
    {
        if ($deleteOldOne && $vehicle->base_image) {
            $this->deleteFile($vehicle->base_image);
        }

        $vehicle->base_image = $this->resolveUploadedOrPresignedFile(
            $image,
            Vehicle::FILES_DIRECTORY,
            $vehicle
        );
        $vehicle->save();
    }

    /**
     * @param  array<int, mixed>  $images
     */
    private function handlePresignedImages(Vehicle $vehicle, array $images, int|string $createdBy): void
    {
        foreach ($images as $imageItem) {
            $key = is_string($imageItem) ? $imageItem : ($imageItem['key'] ?? null);

            if (! is_string($key)) {
                continue;
            }

            $vehicle->images()->create([
                'image' => $this->moveTempFileToModel($key, $vehicle),
                'created_by' => $createdBy,
            ]);
        }
    }

    /**
     * Handle upload images
     *
     * @param  int  $created_by
     * @return void
     */
    private function handleUploadImages(Vehicle $vehicle, array $images, $created_by)
    {
        foreach ($images as $image) {
            $vehicle->images()->create([
                'image' => $this->uploadFile($image, Vehicle::FILES_DIRECTORY),
                'created_by' => $created_by,
            ]);
        }
    }

    /**
     * Handle deleted images
     *
     * @return void
     */
    private function handleDeletedImages(Vehicle $vehicle, array $deletedImages)
    {
        $images = $vehicle->images()->whereIn('id', $deletedImages)->get();
        foreach ($images as $image) {
            $this->deleteFile($image->image);
            $image->delete();
        }
    }

    public function reorder(array $officials): bool
    {
        try {
            DB::beginTransaction();
            foreach ($officials as $official) {
                $this->vehicleRepository->updateOne(['order' => $official['order']], $official['id']);
            }
            DB::commit();

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Set whether a vehicle official should use custom images or model images
     *
     * @return Vehicle
     */
    public function setCustomMediaFlag(int $id, bool $hasCustomMedia)
    {
        $vehicle = $this->vehicleRepository->findOrFail($id);
        $vehicle->update(['has_custom_media' => $hasCustomMedia]);

        return $vehicle;
    }

    /**
     * Toggle vehicle status between ACTIVE and INACTIVE
     */
    public function toggleStatus(int $id): bool
    {
        try {
            $vehicle = $this->vehicleRepository->findOrFail($id);

            // Toggle between ACTIVE (1) and INACTIVE (0)
            $newStatus = $vehicle->status == VehicleStatusEnum::ACTIVE
                ? VehicleStatusEnum::INACTIVE
                : VehicleStatusEnum::ACTIVE;

            return $vehicle->update(['status' => $newStatus]);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Import vehicles from Excel/CSV. Stores file and dispatches queued job.
     */
    public function importVehicles(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, ?int $createdBy = null, bool $override = true): array
    {
        $allowedMimes = ['xlsx', 'xls', 'csv'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMimes, true)) {
            throw new \InvalidArgumentException(__('vehicle::app.import.invalid_file_type'));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('vehicle::app.import.file_too_large'));
        }

        $filePath = $this->uploadFile($file, 'vehicle_imports', 'local');
        if (! $filePath) {
            throw new \RuntimeException(__('vehicle::app.import.failed_to_upload'));
        }

        $jobId = (string) Str::uuid();
        ImportVehiclesJob::dispatch($filePath, $chunkSize, $jobId, $createdBy, $override);

        return [
            'job_id' => $jobId,
            'message' => __('vehicle::app.import.job_dispatched'),
            'file_path' => $filePath,
            'file_size' => $this->formatBytes($file->getSize()),
            'chunk_size' => $chunkSize,
        ];
    }

    /**
     * Validate an import file and run an import preview, returning preview stats/results.
     * Also includes utility to list vehicles by contract rules (per-model year constraints).
     */
    public function validateImportVehicles(UploadedFile $file, int $chunkSize = 500, ?int $createdBy = null, bool $override = true): array
    {
        try {
            $allowedMimes = ['xlsx', 'xls', 'csv'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedMimes, true)) {
                return [
                    'success' => false,
                    'message' => __('vehicle::app.import.invalid_file_type'),
                    'errors' => ['file' => [__('vehicle::app.import.invalid_file_type')]],
                ];
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                return [
                    'success' => false,
                    'message' => __('vehicle::app.import.file_too_large'),
                    'errors' => ['file' => [__('vehicle::app.import.file_too_large')]],
                ];
            }

            $filePath = $this->uploadFile($file, 'vehicle_imports', 'local');
            if (! $filePath) {
                return [
                    'success' => false,
                    'message' => __('vehicle::app.import.failed_to_upload'),
                    'errors' => ['file' => [__('vehicle::app.import.failed_to_upload')]],
                ];
            }

            try {
                $import = new VehiclesImportPreview($chunkSize, $createdBy, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('vehicle::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('vehicle::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * List vehicles whose model IDs and year fall within the contract's allowed vehicle type entries.
     * Standard VehicleFilter filters are applied in addition to the per-model year constraints.
     *
     * @param  \Illuminate\Support\Collection  $vehicleTypeEntries  Objects with vehicle_model_id, year_from, year_to
     */
    public function listByContract(
        \Illuminate\Support\Collection $vehicleTypeEntries,
        array $filters = [],
        array $with = [],
        ?string $sortBy = 'created_at',
        string $sortDirection = 'desc'
    ) {
        $query = $this->buildContractVehicleQuery($vehicleTypeEntries, $filters, $with, $sortBy, $sortDirection);

        return $query->paginate(config('app.pagination.per_page'));
    }

    public function listForDropdownByContract(
        \Illuminate\Support\Collection $vehicleTypeEntries,
        array $filters = [],
        array $with = [],
        ?string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        ?int $perPage = null
    ) {
        $query = $this->buildContractVehicleQuery($vehicleTypeEntries, $filters, $with, $sortBy, $sortDirection);

        return AdminDropdown::resolve($query, $perPage ?? AdminDropdown::perPageFromConfig());
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $vehicleTypeEntries
     */
    private function buildContractVehicleQuery(
        \Illuminate\Support\Collection $vehicleTypeEntries,
        array $filters,
        array $with,
        ?string $sortBy,
        string $sortDirection
    ): \Illuminate\Database\Eloquent\Builder {
        $query = $this->vehicleRepository->getAll($filters, $with, [], $sortBy, $sortDirection);

        $query->where(function ($q) use ($vehicleTypeEntries) {
            foreach ($vehicleTypeEntries as $entry) {
                $q->orWhere(function ($inner) use ($entry) {
                    $inner->where('vehicle_model_id', $entry->vehicle_model_id);
                    if ($entry->year_from !== null) {
                        $inner->where('year', '>=', $entry->year_from);
                    }
                    if ($entry->year_to !== null) {
                        $inner->where('year', '<=', $entry->year_to);
                    }
                });
            }
        });

        return $query;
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
     * Export vehicles directly and return file download
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportVehicles(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->vehicleRepository->getVehiclesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('vehicle::app.export.no_vehicles_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new \Modules\Vehicle\App\Exports\VehicleExport($filters, $chunkSize);

            $fileName = 'vehicles_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('vehicle::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
