<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\UploadFileTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Exports\TenantBranchesExport;
use Modules\Tenant\App\Imports\TenantBranchesImportPreview;
use Modules\Tenant\App\Jobs\ImportTenantBranchesJob;
use Modules\Tenant\App\Repositories\TenantBranchRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TenantBranchService extends BaseService implements TenantBranchServiceInterface
{
    use UploadFileTrait;

    private const ALLOWED_IMPORT_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const MAX_IMPORT_FILE_SIZE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly TenantBranchRepository $tenantBranchRepository,
    ) {}

    /**
     * {@inheritdoc}
     */
    protected function getRepository(): CustomBaseRepository
    {
        return $this->tenantBranchRepository;
    }

    // Note: createOne/updateOne are overridden below (not inherited) because
    // a branch and its single address live in two tables linked by a 1:1
    // relation (branch_addresses.branch_id is unique). The validated payload
    // carries address fields nested under `address`; we split the payload and
    // persist the address through TenantBranch::address().
    //
    // The created_by/updated_by morph columns are populated automatically
    // by TracksUserActionsTrait (it associates Auth::user() on creating/
    // updating). Tenant isolation rule: tenant_id is resolved upstream —
    // the admin controller passes it in the validated body and the tenant
    // controller merges its own tenant_id — it is never defaulted here.
    // The address's tenant_id is copied from the owning branch, never the
    // request, so an address row can never escape its tenant.

    /**
     * Keys pulled out of the validated payload and written to branch_addresses.
     */
    private function addressFields(): array
    {
        return ['type', 'label', 'phone', 'address', 'latitude', 'longitude', 'city_id', 'state_id', 'country_id', 'postal_code'];
    }

    /**
     * {@inheritdoc}
     *
     * Creates the branch and its single address atomically.
     */
    public function createOne(array $data): Model
    {
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $addressData) {
            $branch = $this->tenantBranchRepository->createOne($data);

            if (! $branch) {
                throw new \Exception(__('basemodule::app.create-failed'));
            }

            $branch->address()->create(array_merge(
                ['tenant_id' => $branch->tenant_id],
                $addressData
            ));

            return $branch->fresh(['address']);
        });
    }

    /**
     * Update a branch and its single address atomically.
     *
     * Overridden (instead of inheriting BaseService::updateOne) so the nested
     * address payload is upserted onto branch_addresses.
     */
    public function updateOne(array $data, int $id): bool
    {
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $addressData, $id) {
            $updated = $this->tenantBranchRepository->updateOne($data, $id);

            if (! $updated) {
                throw new \Exception(__('basemodule::app.update-failed'));
            }

            if ($addressData !== []) {
                $branch = $this->tenantBranchRepository->getOneById($id);
                $branch?->address()->updateOrCreate(
                    ['branch_id' => $branch->id],
                    array_merge(['tenant_id' => $branch->tenant_id], $addressData)
                );
            }

            return true;
        });
    }

    /**
     * Pull the `address` sub-array out of the payload, returning the remaining
     * branch-only data by reference and the address data by value.
     */
    private function extractAddressData(array &$data): array
    {
        $nested = is_array($data['address'] ?? null) ? $data['address'] : [];

        unset($data['address']);

        return array_intersect_key($nested, array_flip($this->addressFields()));
    }

    // ------------------------------------------------------------------
    // Branch-specific operations
    // ------------------------------------------------------------------

    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->tenantBranchRepository
            ->getByTenantId($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Find one branch scoped to a tenant, or null.
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        return $this->tenantBranchRepository->findOneByTenantId($tenantId, $id, $with, $selected, $withCount);
    }

    /**
     * Export branches as an xlsx download, or an error payload when none match.
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->tenantBranchRepository->getTenantBranchesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('tenant::app.export.no_tenant_branches_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new TenantBranchesExport($filters, $chunkSize);

            $fileName = 'tenant_branches_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, Excel::XLSX, [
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
     * Dispatch tenant branches import job.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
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
            ImportTenantBranchesJob::dispatch($filePath, $chunkSize, $jobId, $override);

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

    /**
     * Validate tenant branches import without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            try {
                $import = new TenantBranchesImportPreview($chunkSize, $override);
                \Maatwebsite\Excel\Facades\Excel::import($import, $filePath, 'local');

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
                'message' => __('tenant::app.import.invalid_file_type'),
                'errors' => ['file' => [__('tenant::app.import.invalid_file_type')]],
            ];
        }

        if ($file->getSize() > self::MAX_IMPORT_FILE_SIZE_BYTES) {
            return [
                'success' => false,
                'message' => __('tenant::app.import.file_too_large'),
                'errors' => ['file' => [__('tenant::app.import.file_too_large')]],
            ];
        }

        $filePath = $this->uploadFile($file, 'tenant_branch_imports', 'local');
        if (! $filePath) {
            return [
                'success' => false,
                'message' => __('tenant::app.import.failed_to_upload'),
                'errors' => ['file' => [__('tenant::app.import.failed_to_upload')]],
            ];
        }

        return [
            'success' => true,
            'file_path' => $filePath,
        ];
    }
}
