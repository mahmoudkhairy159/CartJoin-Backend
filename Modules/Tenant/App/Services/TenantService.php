<?php

namespace Modules\Tenant\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Services\WorkingHoursService;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Exports\TenantsExport;
use Modules\Tenant\App\Imports\TenantsImportPreview;
use Modules\Tenant\App\Jobs\ImportTenantsJob;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Repositories\TenantRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TenantService extends BaseService implements TenantServiceInterface
{
    use UploadFileTrait;

    private const IMPORT_ALLOWED_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const IMPORT_MAX_FILE_SIZE = 10 * 1024 * 1024;

    public function __construct(
        protected TenantRepository $tenantRepository,
        protected WorkingHoursService $workingHoursService,
    ) {
        $this->model = new Tenant;
    }

    protected Tenant $model;

    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->tenantRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    public function create(array $data)
    {
        if (request()->hasFile('image')) {
            $data['image'] = $this->uploadFile(request()->file('image'), Tenant::FILES_DIRECTORY);
        }
        // Generate code if not provided
        if (empty($data['code'])) {
            $locale = 'en';
            if (isset($data[$locale]['name']) && ! empty($data[$locale]['name'])) {
                $nameForCode = $data[$locale]['name'];
            }
            $data['code'] = $this->generateUniqueCode($nameForCode ?? Str::random(8));
        }
        $tenant = $this->tenantRepository->createOne($data);

        return $tenant;
    }

    public function find(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        return $this->tenantRepository->getOneById($id, $with, $selected, $withCount);
    }

    public function update(int $id, array $data)
    {
        $model = $this->model->findOrFail($id);
        if (request()->hasFile('image')) {
            if ($model->image) {
                $this->deleteFile($model->image);
            }
            $data['image'] = $this->uploadFile(request()->file('image'), Tenant::FILES_DIRECTORY);
        }

        return $this->tenantRepository->updateOne($data, $id);
    }

    public function delete(int $id)
    {
        return $this->tenantRepository->deleteOne($id);
    }

    public function updateWorkingHours(int $id, array $data)
    {
        $tenant = $this->model->findOrFail($id);
        $this->workingHoursService->createOrUpdate($tenant, $data['working_days']);

        return $tenant;
    }

    public function updateOwners(int $id, array $data): void
    {
        $tenant = $this->model->findOrFail($id);

        TenantAdmin::where('tenant_id', $tenant->id)->update(['is_owner' => false]);

        if (! empty($data['owner_ids'])) {
            TenantAdmin::where('tenant_id', $tenant->id)
                ->whereIn('id', $data['owner_ids'])
                ->update(['is_owner' => true]);
        }
    }

    /**
     * Export tenants directly and return file download
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->tenantRepository->getTenantsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('tenant::app.export.no_tenants_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new TenantsExport($filters, $chunkSize);

            $fileName = 'tenants_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Dispatch import tenants job.
     */
    public function import(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        try {
            if ($validationError = $this->validateImportFile($file)) {
                return $validationError;
            }

            $filePath = $this->uploadImportFile($file, 'tenant_imports');
            if (! $filePath) {
                return $this->failedUploadResponse();
            }

            $jobId = Str::uuid()->toString();
            ImportTenantsJob::dispatch($filePath, $chunkSize, $jobId, $override);

            return [
                'success' => true,
                'message' => __('tenant::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('tenant::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImport(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        try {
            if ($validationError = $this->validateImportFile($file)) {
                return $validationError;
            }

            $filePath = $this->uploadImportFile($file, 'tenant_imports');
            if (! $filePath) {
                return $this->failedUploadResponse();
            }

            try {
                $import = new TenantsImportPreview($chunkSize, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('tenant::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('tenant::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = floor(log($bytes, 1024));

        return round($bytes / (1024 ** $i), 2).' '.($units[$i] ?? 'B');
    }

    private function validateImportFile(UploadedFile $file): ?array
    {
        if (! in_array(strtolower($file->getClientOriginalExtension()), self::IMPORT_ALLOWED_EXTENSIONS)) {
            return [
                'success' => false,
                'message' => __('tenant::app.import.invalid_file_type'),
                'errors' => ['file' => [__('tenant::app.import.invalid_file_type')]],
            ];
        }

        if ($file->getSize() > self::IMPORT_MAX_FILE_SIZE) {
            return [
                'success' => false,
                'message' => __('tenant::app.import.file_too_large'),
                'errors' => ['file' => [__('tenant::app.import.file_too_large')]],
            ];
        }

        return null;
    }

    private function uploadImportFile(UploadedFile $file, string $directory): ?string
    {
        return $this->uploadFile($file, $directory, 'local');
    }

    private function failedUploadResponse(): array
    {
        return [
            'success' => false,
            'message' => __('tenant::app.import.failed_to_upload'),
            'errors' => ['file' => [__('tenant::app.import.failed_to_upload')]],
        ];
    }

    /**
     * Generate a unique code based on the tenant's code
     */
    private function generateUniqueCode(string $code): string
    {
        // Clean the code: remove special characters, convert to lowercase, replace spaces with underscores
        $baseCode = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $code));
        $baseCode = preg_replace('/\s+/', '_', trim($baseCode));

        // Ensure minimum length of 6 characters
        if (strlen($baseCode) < 6) {
            $baseCode = $baseCode.'_admin';
        }

        // Truncate to maximum 250 characters to leave room for suffix
        $baseCode = substr($baseCode, 0, 250);

        $code = $baseCode;
        $counter = 1;

        // Keep generating until we find a unique code
        while ($this->tenantRepository->findByCode($code)) {
            $suffix = '_'.$counter;
            $maxLength = 256 - strlen($suffix);
            $code = substr($baseCode, 0, $maxLength).$suffix;
            $counter++;
        }

        return $code;
    }

    public function toggleIsActive(int $id): bool
    {
        return $this->tenantRepository->toggleIsActive($id);
    }

    // BaseServiceInterface delegates

    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->list($filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount);
    }

    public function createOne(array $data): Model
    {
        $record = $this->create($data);

        if (! $record) {
            throw new \Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model
    {
        $record = $this->find($id, $with, $selected, $withCount);

        if (! $record) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return $record;
    }

    public function updateOne(array $data, int $id): bool
    {
        $updated = $this->update($id, $data);

        if (! $updated) {
            throw new \Exception(__('basemodule::app.update-failed'));
        }

        return (bool) $updated;
    }

    public function deleteOne(int $id): bool
    {
        $deleted = $this->delete($id);

        if (! $deleted) {
            throw new \Exception(__('basemodule::app.delete-failed'));
        }

        return (bool) $deleted;
    }
}
