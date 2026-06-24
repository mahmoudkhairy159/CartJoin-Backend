<?php

namespace Modules\Tenant\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Services\WorkingHoursService;
use Modules\Tenant\App\Contracts\TenantAdminServiceInterface;
use Modules\Tenant\App\Exports\TenantAdminsExport;
use Modules\Tenant\App\Imports\TenantAdminsImportPreview;
use Modules\Tenant\App\Jobs\ImportTenantAdminsJob;
use Modules\Tenant\App\Models\TenantAdmin;
use Modules\Tenant\App\Repositories\TenantAdminRepository;

class TenantAdminService extends BaseService implements TenantAdminServiceInterface
{
    use UploadFileTrait;

    private const IMPORT_ALLOWED_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const IMPORT_MAX_FILE_SIZE = 10 * 1024 * 1024;

    public function __construct(
        protected TenantAdminRepository $tenantAdminRepository,
        protected WorkingHoursService $workingHoursService
    ) {}

    /**
     * List tenant admins with filters
     *
     * @param  int  $perPage
     */
    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->tenantAdminRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * List tenant admins with filters
     *
     * @param  int  $tenantId
     * @param  int  $perPage
     */
    public function listTenantAdmins($tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->tenantAdminRepository
            ->getAllTenantAdmins($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Create a new tenant admin
     */
    public function create(array $data): TenantAdmin
    {
        return DB::transaction(function () use ($data) {

            // Generate username if not provided
            if (empty($data['username'])) {
                $data['username'] = $this->generateUniqueUsername($data['name']);
            }
            if (request()->hasFile('image')) {
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY);
            }

            $tenantAdmin = $this->tenantAdminRepository->create($data);

            if (isset($data['working_days']) && is_array($data['working_days'])) {
                $this->workingHoursService->createOrUpdate($tenantAdmin, $data['working_days']);
            }

            return $tenantAdmin;
        });
    }

    /**
     * Find tenant admin by ID
     */
    public function find(int $id, array $with = [], array $selected = [], array $withCount = []): ?TenantAdmin
    {
        return $this->tenantAdminRepository->getOneById($id, $with, $selected, $withCount);
    }

    /**
     * Update tenant admin
     */
    public function update(int $id, array $data): TenantAdmin
    {
        return DB::transaction(function () use ($id, $data) {
            // Find the tenant admin by ID
            $tenantAdmin = $this->tenantAdminRepository->findOrFail($id);

            // Handle password update if provided
            if (! isset($data['password']) || ! $data['password']) {
                unset($data['password']);
            }

            // Handle image upload if provided
            if (request()->hasFile('image')) {
                // Delete old image if exists
                if ($tenantAdmin->image) {
                    $this->deleteFile($tenantAdmin->image);
                }
                // Upload new image
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY);
            }

            if (isset($data['working_days']) && is_array($data['working_days'])) {
                $this->workingHoursService->createOrUpdate($tenantAdmin, $data['working_days']);
            }

            // Update tenant admin and return result
            return $this->tenantAdminRepository->update($data, $id);
        });
    }

    /**
     * Delete tenant admin
     */
    public function delete(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $tenantAdmin = $this->tenantAdminRepository->filter(request()->all())->findOrFail($id);

            if ($tenantAdmin->image) {
                $this->deleteFile($tenantAdmin->image);
            }

            return $this->tenantAdminRepository->delete($id);
        });
    }

    /**
     * Update tenant admin password
     */
    public function updatePassword(int $id, array $data): bool
    {
        $tenantAdmin = $this->tenantAdminRepository->filter(request()->all())->findOrFail($id);

        if (! Hash::check($data['old_password'], $tenantAdmin->password)) {
            throw new \Exception('Old password is incorrect');
        }

        return $this->tenantAdminRepository->update([
            'password' => $data['password'],
        ], $id);
    }

    /**
     * Set FCM token for tenant admin
     *
     * @return mixed
     */
    public function setTenantAdminFcmToken(array $data)
    {
        return $this->tenantAdminRepository->setTenantAdminFcmToken($data);
    }

    /**
     * Get tenant admin notification settings
     *
     * @param  TenantAdmin  $tenantAdmin
     * @return mixed
     */
    public function getTenantAdminNotificationSettings($tenantAdmin)
    {
        return $this->tenantAdminRepository->getTenantAdminNotificationSettings($tenantAdmin);
    }

    /**
     * Update tenant admin notification settings
     *
     * @param  TenantAdmin  $tenantAdmin
     * @return mixed
     */
    public function updateTenantAdminNotificationSettings($tenantAdmin, array $data)
    {
        return $this->tenantAdminRepository->updateTenantAdminNotificationSettings($tenantAdmin, $data);
    }

    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->tenantAdminRepository->getTenantAdminsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('tenant::app.export.no_tenant_admins_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new TenantAdminsExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'tenant_admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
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
     * Dispatch import tenant admins job.
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            if ($validationError = $this->validateImportFile($file)) {
                return $validationError;
            }

            $filePath = $this->uploadImportFile($file, 'tenant_admin_imports');
            if (! $filePath) {
                return $this->failedUploadResponse();
            }

            $jobId = Str::uuid()->toString();
            ImportTenantAdminsJob::dispatch($filePath, $chunkSize, $jobId, $tenantId, $override);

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
            if ($validationError = $this->validateImportFile($file)) {
                return $validationError;
            }

            $filePath = $this->uploadImportFile($file, 'tenant_admin_imports');
            if (! $filePath) {
                return $this->failedUploadResponse();
            }

            try {
                $import = new TenantAdminsImportPreview($chunkSize, $tenantId, $override);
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
        $i = $bytes > 0 ? floor(log($bytes, 1024)) : 0;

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
     * Generate a unique username based on the admin's name
     */
    private function generateUniqueUsername(string $name): string
    {
        // Clean the name: remove special characters, convert to lowercase, replace spaces with underscores
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        // Ensure minimum length of 6 characters
        if (strlen($baseUsername) < 6) {
            $baseUsername = $baseUsername.'_tenant_admin';
        }

        // Truncate to maximum 250 characters to leave room for suffix
        $baseUsername = substr($baseUsername, 0, 250);

        $username = $baseUsername;
        $counter = 1;

        // Keep generating until we find a unique username
        while ($this->tenantAdminRepository->findByIdentity($username)) {
            $suffix = '_'.$counter;
            $maxLength = 256 - strlen($suffix);
            $username = substr($baseUsername, 0, $maxLength).$suffix;
            $counter++;
        }

        return $username;
    }

    public function deactivateAdmin(int $id): bool
    {
        return $this->tenantAdminRepository->deactivateAdmin($id);
    }

    public function toggleIsActive(int $id): bool
    {
        $tenantAdmin = $this->tenantAdminRepository->getOneById($id);

        if (! $tenantAdmin) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return (bool) $this->tenantAdminRepository->update(['is_active' => ! $tenantAdmin->is_active], $id);
    }

    /**
     * Restore tenant admin account.
     */
    public function restoreTenantAdminAccount(int $id)
    {
        return $this->tenantAdminRepository->restoreTenantAdminAccount($id);
    }

    // BaseServiceInterface delegates

    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->list($filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount);
    }

    public function createOne(array $data): Model
    {
        return $this->create($data);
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
