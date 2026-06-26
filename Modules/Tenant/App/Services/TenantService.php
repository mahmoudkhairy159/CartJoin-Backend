<?php

namespace Modules\Tenant\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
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

    public function toggleIsActive(int $id): bool
    {
        return $this->tenantRepository->toggleIsActive($id);
    }

   
   

 

   

   
}
