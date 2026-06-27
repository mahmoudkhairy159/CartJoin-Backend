<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Services\WorkingHoursService;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Exports\TenantAdminsExport;
use Modules\TenantAdmin\App\Imports\TenantAdminsImportPreview;
use Modules\TenantAdmin\App\Jobs\ImportTenantAdminsJob;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;

class TenantAdminService extends BaseService implements TenantAdminServiceInterface
{
    use UploadFileTrait;

    private const IMPORT_ALLOWED_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const IMPORT_MAX_FILE_SIZE = 10 * 1024 * 1024;

    public function __construct(
        private readonly TenantAdminRepository $tenantAdminRepository,
        private readonly WorkingHoursService $workingHoursService
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->tenantAdminRepository;
    }

    public function listTenantAdmins(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->tenantAdminRepository
            ->getAllTenantAdmins($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Keys pulled out of the validated payload and written to tenant_admin_addresses.
     */
    private function addressFields(): array
    {
        return ['type', 'label', 'phone', 'address', 'latitude', 'longitude', 'city_id', 'state_id', 'country_id', 'postal_code'];
    }

    /**
     * Pull the `address` sub-array out of the payload, returning the remaining
     * admin-only data by reference and the address data by value.
     */
    private function extractAddressData(array &$data): array
    {
        $nested = is_array($data['address'] ?? null) ? $data['address'] : [];

        unset($data['address']);

        return array_intersect_key($nested, array_flip($this->addressFields()));
    }

    /** @throws Exception */
    public function createOne(array $data): TenantAdmin
    {
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $addressData) {
            if (empty($data['username'])) {
                $data['username'] = $this->generateUniqueUsername($data['name']);
            }

            if (request()->hasFile('image')) {
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY);
            }

            $tenantAdmin = $this->tenantAdminRepository->createOne($data);

            if (! $tenantAdmin) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            if ($addressData !== []) {
                // Tenant isolation: tenant_id is copied from the owning admin,
                // never the request body, so an address row can never escape its tenant.
                $tenantAdmin->address()->create(array_merge(
                    ['tenant_id' => $tenantAdmin->tenant_id],
                    $addressData
                ));
            }

            if (isset($data['working_days']) && is_array($data['working_days'])) {
                $this->workingHoursService->createOrUpdate($tenantAdmin, $data['working_days']);
            }

            return $tenantAdmin->fresh(['address']);
        });
    }

    /** @throws Exception */
    public function updateOne(array $data, int $id): bool
    {
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $addressData, $id) {
            $tenantAdmin = $this->tenantAdminRepository->findOrFail($id);

            if (empty($data['password'])) {
                unset($data['password']);
            }

            if (request()->hasFile('image')) {
                if ($tenantAdmin->image) {
                    $this->deleteFile($tenantAdmin->image);
                }
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY);
            }

            if (isset($data['working_days']) && is_array($data['working_days'])) {
                $this->workingHoursService->createOrUpdate($tenantAdmin, $data['working_days']);
            }

            $updated = $this->tenantAdminRepository->updateOne($data, $id);

            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            if ($addressData !== []) {
                $tenantAdmin->address()->updateOrCreate(
                    ['admin_id' => $tenantAdmin->id],
                    array_merge(['tenant_id' => $tenantAdmin->tenant_id], $addressData)
                );
            }

            return true;
        });
    }

    /** @throws Exception */
    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $tenantAdmin = $this->tenantAdminRepository->findOrFail($id);

            if ($tenantAdmin->image) {
                $this->deleteFile($tenantAdmin->image);
            }

            $deleted = $this->tenantAdminRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            return true;
        });
    }

    public function setTenantAdminFcmToken(array $data): mixed
    {
        return $this->tenantAdminRepository->setTenantAdminFcmToken($data);
    }

    public function deactivateAdmin(int $id): bool
    {
        return $this->tenantAdminRepository->deactivateAdmin($id);
    }

    public function toggleIsActive(int $id): bool
    {
        $tenantAdmin = $this->tenantAdminRepository->getOneById($id);

        if (! $tenantAdmin) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return (bool) $this->tenantAdminRepository->updateOne(['is_active' => ! $tenantAdmin->is_active], $id);
    }

    public function restoreTenantAdminAccount(int $id): mixed
    {
        return $this->tenantAdminRepository->restoreTenantAdminAccount($id);
    }

    public function export(array $filters = [], int $chunkSize = 1000): mixed
    {
        try {
            $estimatedCount = $this->tenantAdminRepository->getTenantAdminsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('tenantadmin::app.export.no_tenant_admins_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new TenantAdminsExport($filters, $chunkSize);
            $fileName = 'tenant_admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            if ($error = $this->validateImportFile($file)) {
                return $error;
            }

            $filePath = $this->uploadFile($file, 'tenant_admin_imports', 'local');
            if (! $filePath) {
                return $this->failedUploadResponse();
            }

            $jobId = Str::uuid()->toString();
            ImportTenantAdminsJob::dispatch($filePath, $chunkSize, $jobId, $tenantId, $override);

            return [
                'success' => true,
                'message' => __('tenantadmin::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            if ($error = $this->validateImportFile($file)) {
                return $error;
            }

            $filePath = $this->uploadFile($file, 'tenant_admin_imports', 'local');
            if (! $filePath) {
                return $this->failedUploadResponse();
            }

            try {
                $import = new TenantAdminsImportPreview($chunkSize, $tenantId, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('tenantadmin::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    private function generateUniqueUsername(string $name): string
    {
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        if (strlen($baseUsername) < 6) {
            $baseUsername .= '_tenant_admin';
        }

        $baseUsername = substr($baseUsername, 0, 250);
        $username = $baseUsername;
        $counter = 1;

        while ($this->tenantAdminRepository->findByIdentity($username)) {
            $suffix = '_'.$counter;
            $username = substr($baseUsername, 0, 256 - strlen($suffix)).$suffix;
            $counter++;
        }

        return $username;
    }

    private function validateImportFile(UploadedFile $file): ?array
    {
        if (! in_array(strtolower($file->getClientOriginalExtension()), self::IMPORT_ALLOWED_EXTENSIONS, true)) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.import.invalid_file_type'),
                'errors' => ['file' => [__('tenantadmin::app.import.invalid_file_type')]],
            ];
        }

        if ($file->getSize() > self::IMPORT_MAX_FILE_SIZE) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.import.file_too_large'),
                'errors' => ['file' => [__('tenantadmin::app.import.file_too_large')]],
            ];
        }

        return null;
    }

    private function failedUploadResponse(): array
    {
        return [
            'success' => false,
            'message' => __('tenantadmin::app.import.failed_to_upload'),
            'errors' => ['file' => [__('tenantadmin::app.import.failed_to_upload')]],
        ];
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = $bytes > 0 ? (int) floor(log($bytes, 1024)) : 0;

        return round($bytes / (1024 ** $i), 2).' '.($units[$i] ?? 'B');
    }
}
