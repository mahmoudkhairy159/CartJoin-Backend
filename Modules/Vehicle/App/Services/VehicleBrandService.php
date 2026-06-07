<?php

namespace Modules\Vehicle\App\Services;

use App\Support\AdminDropdown;
use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Vehicle\App\Contracts\VehicleBrandServiceInterface;
use Modules\Vehicle\App\Imports\VehicleBrandModelTypeImportPreview;
use Modules\Vehicle\App\Jobs\ImportVehicleBrandModelTypeJob;
use Modules\Vehicle\App\Models\VehicleBrand;
use Modules\Vehicle\App\Repositories\VehicleBrandRepository;

class VehicleBrandService implements VehicleBrandServiceInterface
{
    use UploadFileTrait;

    protected $vehicleBrandRepository;

    protected $model;

    public function __construct(VehicleBrandRepository $vehicleBrandRepository)
    {
        $this->vehicleBrandRepository = $vehicleBrandRepository;
        $this->model = new VehicleBrand;
    }

    public function list(array $filters, array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        return $this->vehicleBrandRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $withCount
        );
    }

    public function listForDropdown(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = [],
        ?int $perPage = null
    ) {
        $query = $this->model->filter($filters);

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if (! empty($sortBy)) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('order', 'asc');
        }

        return AdminDropdown::resolve($query, $perPage);
    }

    public function create(array $data)
    {
        if (request()->hasFile('logo_white')) {
            $data['logo_white'] = $this->uploadFile(request()->file('logo_white'), VehicleBrand::FILES_DIRECTORY);
        }
        if (request()->hasFile('logo_black')) {
            $data['logo_black'] = $this->uploadFile(request()->file('logo_black'), VehicleBrand::FILES_DIRECTORY);
        }

        return $this->vehicleBrandRepository->createOne($data);
    }

    public function find(string $id, array $with = [])
    {
        return $this->vehicleBrandRepository->with($with)->find($id);
    }

    public function update(int $id, array $data)
    {
        $model = $this->model->findOrFail($id);
        if (request()->hasFile('logo_white')) {
            if ($model->logo_white) {
                $this->deleteFile($model->logo_white);
            }
            $data['logo_white'] = $this->uploadFile(request()->file('logo_white'), VehicleBrand::FILES_DIRECTORY);
        }
        if (request()->hasFile('logo_black')) {
            if ($model->logo_black) {
                $this->deleteFile($model->logo_black);
            }
            $data['logo_black'] = $this->uploadFile(request()->file('logo_black'), VehicleBrand::FILES_DIRECTORY);
        }

        return $this->vehicleBrandRepository->updateOne($data, $id);
    }

    public function delete(int $id)
    {
        return $this->vehicleBrandRepository->deleteOne($id);
    }

    public function reorder(array $brands): bool
    {
        foreach ($brands as $brand) {
            $this->vehicleBrandRepository->updateOne(['order' => $brand['order'], 'status' => $brand['status']], $brand['id']);
        }

        return true;
    }

    public function getByCountryId(string $country_id, array $with = [])
    {
        return $this->vehicleBrandRepository
            ->with($with)
            ->filter(['country' => $country_id])
            ->orderBy('order', 'asc')
            // ->paginate(config('app.pagination.per_page'));
            ->get();
    }

    /**
     * Import vehicle brands, models, and model types from an Excel/CSV file.
     * Stores the file and dispatches a queued job to process it.
     */
    public function importVehicleBrandModelType(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        $allowedMimes = ['xlsx', 'xls', 'csv'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMimes, true)) {
            throw new \InvalidArgumentException(__('vehicle::app.import.invalid_file_type'));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException(__('vehicle::app.import.file_too_large'));
        }

        $filePath = $this->uploadFile($file, 'vehicle_brand_model_type_imports', 'local');
        if (! $filePath) {
            throw new \RuntimeException(__('vehicle::app.import.failed_to_upload'));
        }

        $jobId = (string) Str::uuid();
        ImportVehicleBrandModelTypeJob::dispatch($filePath, $chunkSize, $jobId, $override);

        return [
            'job_id' => $jobId,
            'message' => __('vehicle::app.import.job_dispatched'),
            'file_path' => $filePath,
            'file_size' => $this->formatBytes($file->getSize()),
            'chunk_size' => $chunkSize,
        ];
    }

    public function validateImportVehicleBrandModelType(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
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

            $filePath = $this->uploadFile($file, 'vehicle_brand_model_type_imports', 'local');
            if (! $filePath) {
                return [
                    'success' => false,
                    'message' => __('vehicle::app.import.failed_to_upload'),
                    'errors' => ['file' => [__('vehicle::app.import.failed_to_upload')]],
                ];
            }

            try {
                $import = new VehicleBrandModelTypeImportPreview($chunkSize, $override);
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

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = (int) floor(log($bytes, 1024));

        return round($bytes / (1024 ** $i), 2).' '.($units[$i] ?? 'B');
    }
}
