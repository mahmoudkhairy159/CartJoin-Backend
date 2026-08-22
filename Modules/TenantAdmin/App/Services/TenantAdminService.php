<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\HandlesExcelImport;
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
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Imports\TenantAdminsImportPreview;
use Modules\TenantAdmin\App\Jobs\ExportTenantAdminsJob;
use Modules\TenantAdmin\App\Jobs\GenerateTenantAdminsImportPreviewJob;
use Modules\TenantAdmin\App\Jobs\ImportTenantAdminsJob;
use Modules\TenantAdmin\App\Jobs\ImportTenantScopedAdminsJob;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;

class TenantAdminService extends BaseService implements TenantAdminServiceInterface
{
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        private readonly TenantAdminRepository $tenantAdminRepository,
        private readonly WorkingHoursServiceInterface $workingHoursService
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
                $data['username'] = $this->generateUniqueUsername($data['name'], (int) $data['tenant_id']);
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
    public function updateOne(array $data, int $id, ?int $tenantId = null): bool
    {
        // REQ-028-007: defense-in-depth — verify ownership even if the caller
        // skipped its own check. Null $tenantId = cross-tenant caller (Admin).
        $this->requireTenantOwnership($id, $tenantId);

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
                // TENANCY-001: reload after the update so the address is written
                // with the tenant_id that was actually persisted in this same
                // request, never the pre-update value — otherwise a Platform
                // Admin tenant reassignment leaves the address on the old tenant.
                $tenantAdmin->refresh();
                $tenantAdmin->address()->updateOrCreate(
                    ['admin_id' => $tenantAdmin->id],
                    array_merge(['tenant_id' => $tenantAdmin->tenant_id], $addressData)
                );
            }

            return true;
        });
    }

    /** @throws Exception */
    public function deleteOne(int $id, ?int $tenantId = null): bool
    {
        // REQ-028-007: defense-in-depth ownership check.
        $this->requireTenantOwnership($id, $tenantId);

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

    public function deactivateAdmin(int $id, ?int $tenantId = null): bool
    {
        // REQ-028-007: defense-in-depth ownership check.
        $this->requireTenantOwnership($id, $tenantId);

        return $this->tenantAdminRepository->deactivateAdmin($id);
    }

    public function replaceOwners(int $tenantId, array $ownerIds): void
    {
        DB::transaction(function () use ($tenantId, $ownerIds) {
            $this->tenantAdminRepository->clearOwners($tenantId);
            $this->tenantAdminRepository->setOwners($tenantId, $ownerIds);
        });
    }

    public function toggleIsActive(int $id, ?int $tenantId = null): bool
    {
        // REQ-028-007: defense-in-depth ownership check.
        $this->requireTenantOwnership($id, $tenantId);

        $tenantAdmin = $this->tenantAdminRepository->getOneById($id);

        if (! $tenantAdmin) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return (bool) $this->tenantAdminRepository->updateOne(['is_active' => ! $tenantAdmin->is_active], $id);
    }

    public function restoreTenantAdminAccount(int $id, ?int $tenantId = null): mixed
    {
        // REQ-028-007: defense-in-depth ownership check.
        $this->requireTenantOwnership($id, $tenantId);

        return $this->tenantAdminRepository->restoreTenantAdminAccount($id);
    }

    /**
     * REQ-028-007: verify the admin belongs to the acting tenant. Throws a
     * "not found" message (mapped to 404 by the controller) when the id is
     * absent or belongs to another tenant — cross-tenant existence is never
     * enumerable (Constitution Principle I). A null $tenantId skips the check
     * (Platform Admin is cross-tenant by design).
     *
     * @throws Exception
     */
    private function requireTenantOwnership(int $id, ?int $tenantId): void
    {
        if ($tenantId === null) {
            return;
        }

        $tenantAdmin = $this->tenantAdminRepository->getOneById($id);
        if (! $tenantAdmin || (int) $tenantAdmin->tenant_id !== (int) $tenantId) {
            throw new Exception(__('basemodule::app.not-found'));
        }
    }

    /**
     * PERF-001: queued export — generates the workbook on the `exports` queue
     * instead of blocking the API worker with a synchronous Excel::download().
     * Returns an array (accepted/queued handle) in every case, which
     * BaseController::handleExportResult()/handleImportResult() already
     * render as a 200 JSON envelope with the job id.
     */
    public function export(array $filters = [], int $chunkSize = 1000): array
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

            $jobId = Str::uuid()->toString();

            ExportTenantAdminsJob::dispatch($filters, $chunkSize, $jobId)->onQueue('exports');

            return [
                'success' => true,
                'message' => __('tenantadmin::app.export.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'estimated_count' => $estimatedCount,
                ],
            ];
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
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();
            // ARCH-001: explicit onQueue('imports') at every dispatch site, in
            // addition to the job classes' own $queue property, so nothing here
            // can silently fall back to `default`.
            if ($tenantId === null) {
                ImportTenantAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override)->onQueue('imports');
            } else {
                ImportTenantScopedAdminsJob::dispatch($filePath, $chunkSize, $jobId, $tenantId, $override)->onQueue('imports');
            }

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
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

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

    private function generateUniqueUsername(string $name, int $tenantId): string
    {
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        if (strlen($baseUsername) < 6) {
            $baseUsername .= '_tenant_admin';
        }

        $baseUsername = substr($baseUsername, 0, 250);
        $username = $baseUsername;
        $counter = 1;

        while ($this->tenantAdminRepository->findByIdentity($username, $tenantId)) {
            $suffix = '_'.$counter;
            $username = substr($baseUsername, 0, 256 - strlen($suffix)).$suffix;
            $counter++;
        }

        return $username;
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'tenantadmin::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'tenant_admin_imports';
    }
}
