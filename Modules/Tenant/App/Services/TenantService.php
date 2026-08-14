<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\HandlesExcelImport;
use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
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
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        protected TenantRepository $tenantRepository,
        protected WorkingHoursServiceInterface $workingHoursService,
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
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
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

    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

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

    public function toggleIsActive(int $id): bool
    {
        return $this->tenantRepository->toggleIsActive($id);
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'tenant::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'tenant_imports';
    }
}
