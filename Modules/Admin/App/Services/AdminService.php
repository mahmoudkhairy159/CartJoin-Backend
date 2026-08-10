<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\HandlesExcelImport;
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
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        private readonly AdminRepository $adminRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->adminRepository;
    }

    /**
     * Deactivate an admin (idempotent): always targets is_active = 0.
     *
     * Returns `changed: false` when the admin was already inactive, so the
     * controller can distinguish a no-op retry from a real state change. This
     * makes the deactivate route safe to retry/double-click without risking an
     * accidental reactivation (BUG-002).
     *
     * @return array{changed: bool, admin: Admin}
     */
    public function deactivateAdmin(int $adminId): array
    {
        $admin = $this->adminRepository->deactivateAdmin($adminId);

        return [
            'changed' => $admin->wasChanged('is_active'),
            'admin' => $admin,
        ];
    }

    /**
     * Reactivate an admin (idempotent): always targets is_active = 1.
     *
     * The symmetric counterpart to deactivateAdmin(). Distinct route + permission
     * so reactivation can never occur through the deactivate route (BUG-002).
     *
     * @return array{changed: bool, admin: Admin}
     */
    public function reactivateAdmin(int $adminId): array
    {
        $admin = $this->adminRepository->reactivateAdmin($adminId);

        return [
            'changed' => $admin->wasChanged('is_active'),
            'admin' => $admin,
        ];
    }

    /**
     * Toggle an admin's is_active flag (1 ⇄ 0). NOT idempotent.
     *
     * Distinct, honestly named endpoint (POST /{id}/toggle-status) — this is
     * not the deactivate route, so it does not undermine BUG-002's idempotency
     * contract. Returns the resulting is_active value so the controller can
     * report which state the admin landed in.
     */
    public function toggleIsActive(int $adminId): array
    {
        $admin = $this->adminRepository->toggleIsActive($adminId);

        return [
            'is_active' => (int) $admin->is_active,
            'admin' => $admin,
        ];
    }

    public function findByEmail(string $email): ?Admin
    {
        return $this->adminRepository->findByEmail($email);
    }

    public function block(int $adminId): bool
    {
        return $this->adminRepository->block($adminId);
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

    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();
            // REQ-025-002: route bulk imports onto the dedicated `imports`
            // queue (per documentation/ai-context.md's named-queue convention)
            // so they don't compete with default-queue jobs.
            ImportAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override)->onQueue('imports');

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

    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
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

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'admin::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'admin_imports';
    }
}
