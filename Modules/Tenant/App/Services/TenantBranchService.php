<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use App\Traits\UploadFileTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Jobs\EvaluateSubscriptionQuotaWarning;
use Modules\Tenant\App\Contracts\TenantBranchRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Exceptions\BranchLifecycleConflict;
use Modules\Tenant\App\Jobs\GenerateTenantBranchesExportJob;
use Modules\Tenant\App\Jobs\GenerateTenantBranchesImportPreviewJob;
use Modules\Tenant\App\Jobs\ImportTenantBranchesJob;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\Tenant\App\Models\TenantBranchExportJob;

class TenantBranchService extends BaseService implements TenantBranchServiceInterface
{
    use UploadFileTrait;

    private const ALLOWED_IMPORT_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const MAX_IMPORT_FILE_SIZE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly PlatformSpreadsheetJobRepositoryInterface $spreadsheets,

        private readonly TenantBranchRepositoryInterface $tenantBranchRepository,
    ) {}

    /**
     * {@inheritdoc}
     */
    protected function getRepository(): TenantBranchRepositoryInterface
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
     * Non-translatable keys pulled out of the validated payload and written to
     * branch_addresses.
     *
     * `address` is absent: it is translatable and arrives under a locale key
     * (`address.en.address`), which {@see extractAddressData} whitelists
     * separately.
     */
    private function addressFields(): array
    {
        return ['type', 'phone', 'latitude', 'longitude', 'city_id', 'state_id', 'country_id', 'postal_code'];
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
            $context = app(TenantContextInterface::class)->id();
            $tenantId = (int) ($data['tenant_id'] ?? $context);
            abort_if($context !== null && $tenantId !== $context, 404);
            $this->tenantBranchRepository->lockTenant($tenantId);
            $this->tenantBranchRepository->assertNamesAvailable($tenantId, array_intersect_key($data, array_flip($this->supportedLocales())));
            $branch = $this->tenantBranchRepository->createOne($data);

            if (! $branch) {
                throw new \Exception(__('basemodule::app.create-failed'));
            }

            $branch->address()->create(array_merge(
                ['tenant_id' => $branch->tenant_id],
                $addressData
            ));

            return $branch->fresh([
                'address',
                'address.translations',
                'address.city',
                'address.state',
                'address.country',
            ]);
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
        $tenantId = app(TenantContextInterface::class)->id() ?? (int) $this->tenantBranchRepository->lifecycleBranch($id, null)->tenant_id;

        return DB::transaction(function () use ($data, $addressData, $id, $tenantId) {
            $branch = $this->tenantBranchRepository->lifecycleBranch($id, $tenantId, lock: true);
            $this->tenantBranchRepository->assertNamesAvailable((int) $branch->tenant_id, array_intersect_key($data, array_flip($this->supportedLocales())), $id);
            $updated = $this->tenantBranchRepository->updateOne($data, $id);

            if (! $updated) {
                throw new \Exception(__('basemodule::app.update-failed'));
            }

            if ($addressData === []) {
                return true;
            }

            $branch = $this->tenantBranchRepository->getOneById($id);

            if ($branch === null) {
                throw new \Exception(__('basemodule::app.update-failed'));
            }

            $branch->address()->updateOrCreate(
                ['branch_id' => $branch->id],
                array_merge(['tenant_id' => $branch->tenant_id], $addressData)
            );

            return true;
        });
    }

    /**
     * Pull the `address` sub-array out of the payload, returning the remaining
     * branch-only data by reference and the address data by value.
     *
     * Two kinds of key survive the whitelist: the non-translatable columns in
     * {@see addressFields()}, and one sub-array per supported locale carrying
     * the translatable `address`. Astrotomic's `fill()` consumes the locale
     * keys, so both go into the same array.
     */
    private function extractAddressData(array &$data): array
    {
        $nested = is_array($data['address'] ?? null) ? $data['address'] : [];

        unset($data['address']);

        $allowed = array_merge($this->addressFields(), $this->supportedLocales());

        $address = array_intersect_key($nested, array_flip($allowed));

        // `address.type` validates as `nullable`, but the column is NOT NULL
        // with a default — so a caller that says "no particular type", which is
        // what an untouched select sends, produced
        // `Column 'type' cannot be null` and a 500 on every branch created
        // without one. Dropping the key lets the column default apply.
        //
        // Only `type` is treated this way: every other address column really is
        // nullable, and a null there is a caller clearing the value on update.
        if (array_key_exists('type', $address) && $address['type'] === null) {
            unset($address['type']);
        }

        return $address;
    }

    /**
     * @return list<string>
     */
    private function supportedLocales(): array
    {
        return array_values(core()->getSupportedLanguagesKeys());
    }

    // ------------------------------------------------------------------
    // Branch-specific operations
    // ------------------------------------------------------------------

    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->tenantBranchRepository
            ->getByTenantId($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Find one branch scoped to a tenant, or null.
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = [], array $selected = [], array $withCount = [], ?TenantBranchStatus $status = null)
    {
        return $this->tenantBranchRepository->findOneByTenantId($tenantId, $id, $with, $selected, $withCount, $status);
    }

    public function removalPreview(int $id, ?int $tenantId): array
    {
        $branch = $this->tenantBranchRepository->lifecycleBranch($id, $tenantId);
        $blockers = $this->tenantBranchRepository->dependencies($branch);
        $canArchive = ! ($blockers['default_branch'] || $blockers['stock_balances'] || $blockers['active_reservations'] || $blockers['open_orders']);
        $allowed = match ($branch->status) {
            TenantBranchStatus::DRAFT => [TenantBranchStatus::ACTIVE],
            TenantBranchStatus::ACTIVE => $blockers['default_branch'] ? [] : [TenantBranchStatus::CLOSING],
            TenantBranchStatus::CLOSING => [TenantBranchStatus::ACTIVE],
            TenantBranchStatus::ARCHIVED => [],
        };
        if ($canArchive && $branch->status !== TenantBranchStatus::ARCHIVED) {
            $allowed[] = TenantBranchStatus::ARCHIVED;
        }

        return [
            'status' => $branch->status->value,
            'status_label' => $branch->status->label(),
            'allowed_transitions' => array_map(fn (TenantBranchStatus $status): array => ['status' => $status->value, 'label' => $status->label()], $allowed),
            'can_archive' => $canArchive,
            'can_delete' => in_array($branch->status, [TenantBranchStatus::DRAFT, TenantBranchStatus::ARCHIVED], true) && array_filter($blockers) === [],
            'dependencies' => $blockers,
        ];
    }

    public function transition(int $id, ?int $tenantId, array $changes, Model $actor): Model
    {
        $tenantId ??= (int) $this->tenantBranchRepository->lifecycleBranch($id, null)->tenant_id;

        return DB::transaction(function () use ($id, $tenantId, $changes, $actor): Model {
            $branch = $this->tenantBranchRepository->lifecycleBranch($id, $tenantId, lock: true);
            $owner = (int) $branch->tenant_id;
            $previous = $branch->status;
            $next = TenantBranchStatus::from((int) $changes['status']);
            $blockers = $this->tenantBranchRepository->dependencies($branch);

            if ($previous === TenantBranchStatus::ARCHIVED && $next !== $previous
                || $previous !== TenantBranchStatus::DRAFT && $next === TenantBranchStatus::DRAFT
                || $previous === TenantBranchStatus::DRAFT && $next === TenantBranchStatus::CLOSING) {
                throw new BranchLifecycleConflict(__('tenant::branch.invalid-transition'));
            }

            if ($next !== TenantBranchStatus::ACTIVE && $blockers['default_branch']) {
                throw new BranchLifecycleConflict(__('tenant::branch.replace-default'), $blockers);
            }

            if ($next === TenantBranchStatus::ARCHIVED && ($blockers['stock_balances'] || $blockers['active_reservations'] || $blockers['open_orders'])) {
                throw new BranchLifecycleConflict(__('tenant::branch.archive-blocked'), $blockers);
            }

            if ($next === TenantBranchStatus::ACTIVE && $previous !== $next && app()->bound(EntitlementServiceInterface::class)) {
                app(EntitlementServiceInterface::class)->assertCapacity($owner, 'branches');
            }

            if (($changes['is_default'] ?? false) && $next !== TenantBranchStatus::ACTIVE) {
                throw new BranchLifecycleConflict(__('tenant::branch.default-must-be-active'));
            }
            if ($changes['is_default'] ?? false) {
                $this->tenantBranchRepository->clearDefaultBranch($owner, $id);
                $branch->default_for_tenant_id = $owner;
            }

            $branch->status = $next;
            $branch->forceFill(array_intersect_key($changes, array_flip(['is_pickup_point', 'working_hours'])));
            if ($branch->isDirty()) {
                $branch->save();
                app(AuditLogServiceInterface::class)->recordTransactional($owner, 'tenant_branch.lifecycle_changed', $branch, [
                    'previous_status' => $previous->value,
                    'status' => $next->value,
                    'is_default' => $branch->default_for_tenant_id === $owner,
                    'reason' => $changes['reason'],
                ], $actor);
                if ($next === TenantBranchStatus::ACTIVE && $previous !== $next && app()->bound(EntitlementServiceInterface::class)) {
                    EvaluateSubscriptionQuotaWarning::dispatch($owner, 'branches')->afterCommit();
                }
            }

            return $branch->load(['translations', 'address.translations']);
        }, 3);
    }

    public function remove(int $id, ?int $tenantId, ?Model $actor = null): bool
    {
        $tenantId ??= (int) $this->tenantBranchRepository->lifecycleBranch($id, null)->tenant_id;

        return DB::transaction(function () use ($id, $tenantId, $actor): bool {
            $branch = $this->tenantBranchRepository->lifecycleBranch($id, $tenantId, lock: true);
            $blockers = $this->tenantBranchRepository->dependencies($branch);
            if (! in_array($branch->status, [TenantBranchStatus::DRAFT, TenantBranchStatus::ARCHIVED], true) || array_filter($blockers) !== []) {
                throw new BranchLifecycleConflict(__('tenant::branch.delete-blocked'), $blockers);
            }

            app(AuditLogServiceInterface::class)->recordTransactional((int) $branch->tenant_id, 'tenant_branch.deleted', $branch, ['status' => $branch->status->value], $actor);

            return (bool) $branch->delete();
        }, 3);
    }

    public function deleteOne(int $id): bool
    {
        return $this->remove($id, null);
    }

    /**
     * Queue the tenant branches XLSX export on the `exports` queue
     * (PERF-001) and return a job identifier for status/download polling
     * instead of generating the workbook inline.
     */
    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null): array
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

            $job = new TenantBranchExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => TenantBranchExportJobType::EXPORT->value,
                'status' => TenantBranchExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'filters_snapshot' => $filters,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateTenantBranchesExportJob::dispatch($job->public_id);

            return [
                'success' => true,
                'message' => __('tenant::app.export.job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'estimated_count' => $estimatedCount,
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Retrieve the status (and, once completed, a download reference) of a
     * previously queued export/import-preview job. Scoped to the requesting
     * platform admin so no other admin can read a job that is not theirs.
     */
    public function showExportJob(string $publicId, ?int $requesterId, TenantBranchExportJobType $expectedType = TenantBranchExportJobType::EXPORT): array
    {
        $job = $this->spreadsheets->owned(TenantBranchExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== $expectedType) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status === TenantBranchExportJobStatus::COMPLETED && $job->isExpired()) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.job_expired'),
                'errors' => [],
            ];
        }

        $data = [
            'job_id' => $job->public_id,
            'status' => $job->status->name,
            'requested_at' => $job->requested_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->status === TenantBranchExportJobStatus::COMPLETED) {
            $data['expires_at'] = $job->expires_at;
            $data[$job->type === TenantBranchExportJobType::EXPORT ? 'row_count' : 'preview'] =
                $job->type === TenantBranchExportJobType::EXPORT ? $job->row_count : $job->stats_snapshot;
        }

        if ($job->status === TenantBranchExportJobStatus::FAILED) {
            $data['error'] = $job->error_message;
        }

        return [
            'success' => true,
            'message' => __('tenant::app.export.job_status_retrieved'),
            'data' => $data,
        ];
    }

    /**
     * Download a completed export job's workbook. Returns an error payload
     * (never a 404 leak) when the job is missing, unowned, unfinished, or expired.
     *
     * @return array{success: bool, message: string, errors?: array, disk?: string, path?: string, file_name?: string}
     */
    public function downloadExportJob(string $publicId, ?int $requesterId): array
    {
        $job = $this->spreadsheets->owned(TenantBranchExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== TenantBranchExportJobType::EXPORT) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status !== TenantBranchExportJobStatus::COMPLETED) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.job_not_ready'),
                'errors' => [],
            ];
        }

        if ($job->isExpired() || ! Storage::disk($job->storage_disk)->exists($job->file_path)) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.job_expired'),
                'errors' => [],
            ];
        }

        return [
            'success' => true,
            'message' => __('tenant::app.export.job_status_retrieved'),
            'disk' => $job->storage_disk,
            'path' => $job->file_path,
            'file_name' => 'tenant_branches_export_'.$job->public_id.'.xlsx',
        ];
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
            ImportTenantBranchesJob::dispatch($filePath, $chunkSize, $jobId, $override)->onQueue('imports');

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
     * Queue the tenant branches import dry-run preview on the `imports`
     * queue (PERF-001) instead of parsing the whole workbook inline, and
     * return a job identifier for status polling.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true, ?int $requesterId = null): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            $job = new TenantBranchExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => TenantBranchExportJobType::IMPORT_PREVIEW->value,
                'status' => TenantBranchExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateTenantBranchesImportPreviewJob::dispatch($job->public_id, $filePath, $chunkSize, $override);

            return [
                'success' => true,
                'message' => __('tenant::app.import.preview_job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (\Exception $e) {
            if (isset($filePath) && ! ($job->exists ?? false)) {
                Storage::disk('local')->delete($filePath);
            }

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
