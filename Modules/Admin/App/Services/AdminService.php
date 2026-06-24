<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Admin\App\Exports\AdminsExport;
use Modules\Admin\App\Imports\AdminsImportPreview;
use Modules\Admin\App\Jobs\ImportAdminsJob;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;

class AdminService extends BaseService implements AdminServiceInterface
{
    use UploadFileTrait;

    private const ALLOWED_IMPORT_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const MAX_IMPORT_FILE_SIZE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly AdminRepository $adminRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->adminRepository;
    }

    // ── Auth-specific methods ──

    public function toggleIsActive(int $adminId): bool
    {
        return $this->adminRepository->toggleIsActive($adminId);
    }

    public function findByEmail(string $email): ?Admin
    {
        return $this->adminRepository->findByEmail($email);
    }

    public function findByIdentity(string $identity): ?Admin
    {
        return $this->adminRepository->findByIdentity($identity);
    }

    public function updateLoginAttempts(int $adminId, int $attempts, ?string $lastFailedAt = null): bool
    {
        return $this->adminRepository->updateLoginAttempts($adminId, $attempts, $lastFailedAt);
    }

    public function resetLoginAttempts(int $adminId): bool
    {
        return $this->adminRepository->resetLoginAttempts($adminId);
    }

    public function blockAdmin(int $adminId): bool
    {
        return $this->adminRepository->blockAdmin($adminId);
    }

    public function updatePassword(int $adminId, string $password, ?string $rememberToken = null): bool
    {
        return $this->adminRepository->updatePassword($adminId, $password, $rememberToken);
    }

    public function updateProfile(array $data, int $adminId): Admin
    {
        if (isset($data['blocked']) && $data['blocked'] == 0) {
            $data['login_attempts'] = 0;
        }

        $updated = $this->adminRepository->updateOne($data, $adminId);

        if (! $updated) {
            throw new Exception(__('admin::app.auth.profile.update_failed'));
        }

        return $this->adminRepository->find($adminId);
    }

    // ── Export / Import (BaseServiceInterface overrides) ──

    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->adminRepository->getAdminsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('admin::app.export.no_admins_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new AdminsExport($filters, $chunkSize);
            $fileName = 'admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function import(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();
            ImportAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override);

            return [
                'success' => true,
                'message' => __('admin::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImport(UploadedFile $file, int $chunkSize = 500, bool $override = true): array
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
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    // ── Private helpers ──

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
}
