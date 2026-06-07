<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Admin\App\Imports\AdminsImportPreview;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Repositories\AdminRepository;

class AdminService implements AdminServiceInterface
{
    use UploadFileTrait;

    private const ALLOWED_IMPORT_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const MAX_IMPORT_FILE_SIZE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly AdminRepository $adminRepository
    ) {}

    /**
     * Get all admins with filters
     */
    public function getAllAdmins(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->adminRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Create a new admin
     *
     * @throws Exception
     */
    public function createAdmin(array $data): Admin
    {
        $admin = $this->adminRepository->createOne($data);

        if (! $admin) {
            throw new Exception(__('admin::app.admins.create-failed'));
        }

        return $admin;
    }

    /**
     * Find admin by ID
     *
     * @throws Exception
     */
    public function findAdmin(int $id, array $with = [], array $selected = [], array $withCount = []): Admin
    {
        $admin = $this->adminRepository->getOneById($id, $with, $selected, $withCount);

        if (! $admin) {
            throw new Exception(__('admin::app.admins.not-found'));
        }

        return $admin;
    }

    /**
     * Update admin
     *
     * @throws Exception
     */
    public function updateAdmin(array $data, int $id): bool
    {
        $updated = $this->adminRepository->updateOne($data, $id);
        if (! $updated) {
            throw new Exception(__('admin::app.admins.update-failed'));
        }

        return $updated;
    }

    /**
     * Delete admin
     *
     * @throws Exception
     */
    public function deleteAdmin(int $id): bool
    {
        $deleted = $this->adminRepository->deleteOne($id);
        if (! $deleted) {
            throw new Exception(__('admin::app.admins.delete-failed'));
        }

        return $deleted;
    }

    /**
     * Find admin by email
     */
    public function findByEmail(string $email): ?Admin
    {
        return $this->adminRepository->findByEmail($email);
    }

    /**
     * Update admin login attempts
     */
    public function updateLoginAttempts(int $adminId, int $attempts, ?string $lastFailedAt = null): bool
    {
        return $this->adminRepository->updateLoginAttempts($adminId, $attempts, $lastFailedAt);
    }

    /**
     * Reset admin login attempts
     */
    public function resetLoginAttempts(int $adminId): bool
    {
        return $this->adminRepository->resetLoginAttempts($adminId);
    }

    /**
     * Block admin account
     */
    public function blockAdmin(int $adminId): bool
    {
        return $this->adminRepository->blockAdmin($adminId);
    }

    /**
     * Update admin password
     */
    public function updatePassword(int $adminId, string $password, ?string $rememberToken = null): bool
    {
        return $this->adminRepository->updatePassword($adminId, $password, $rememberToken);
    }

    /**
     * Update authenticated admin profile
     *
     * @throws Exception
     */
    public function updateProfile(array $data, int $adminId): Admin
    {
        // Reset login attempts if unblocked
        if (isset($data['blocked']) && $data['blocked'] == 0) {
            $data['login_attempts'] = 0;
        }

        $updated = $this->adminRepository->updateOne($data, $adminId);

        if (! $updated) {
            throw new Exception(__('admin::app.auth.profile.update_failed'));
        }

        return $this->adminRepository->find($adminId);
    }

    /**
     * Export admins directly and return file download
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportAdmins(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->adminRepository->getAdminsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('admin::app.export.no_admins_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new \Modules\Admin\App\Exports\AdminsExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);

        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Dispatch import admins job.
     */
    public function importAdmins(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            $jobId = \Illuminate\Support\Str::uuid()->toString();
            \Modules\Admin\App\Jobs\ImportAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override);

            return [
                'success' => true,
                'message' => __('admin::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImportAdmins(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            try {
                $import = new AdminsImportPreview($chunkSize, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('admin::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.import.failed_to_start'),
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

    private function validateAndUploadImportFile(UploadedFile $file): array
    {
        $fileExtension = strtolower($file->getClientOriginalExtension());
        if (! in_array($fileExtension, self::ALLOWED_IMPORT_EXTENSIONS, true)) {
            return [
                'success' => false,
                'message' => __('admin::app.import.invalid_file_type'),
                'errors' => ['file' => [__('admin::app.import.invalid_file_type')]],
            ];
        }

        if ($file->getSize() > self::MAX_IMPORT_FILE_SIZE_BYTES) {
            return [
                'success' => false,
                'message' => __('admin::app.import.file_too_large'),
                'errors' => ['file' => [__('admin::app.import.file_too_large')]],
            ];
        }

        $filePath = $this->uploadFile($file, 'admin_imports', 'local');
        if (! $filePath) {
            return [
                'success' => false,
                'message' => __('admin::app.import.failed_to_upload'),
                'errors' => ['file' => [__('admin::app.import.failed_to_upload')]],
            ];
        }

        return [
            'success' => true,
            'file_path' => $filePath,
        ];
    }

    /**
     * Deactivate admin
     */
    public function deactivateAdmin(int $adminId): bool
    {
        return $this->adminRepository->deactivateAdmin($adminId);
    }
}
