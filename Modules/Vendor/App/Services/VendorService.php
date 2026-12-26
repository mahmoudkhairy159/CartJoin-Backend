<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Support\ApiPagination;
use App\Traits\HandlesExcelImport;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\VendorRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\Enums\VendorExportJobStatus;
use Modules\Vendor\App\Enums\VendorExportJobType;
use Modules\Vendor\App\Jobs\GenerateVendorsExportJob;
use Modules\Vendor\App\Jobs\GenerateVendorsImportPreviewJob;
use Modules\Vendor\App\Jobs\ImportVendorsJob;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorExportJob;

class VendorService extends BaseService implements VendorServiceInterface
{
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        private readonly PlatformSpreadsheetJobRepositoryInterface $spreadsheets,

        protected VendorRepositoryInterface $vendorRepository
    ) {
        $this->model = new Vendor;
    }

    protected function getRepository(): VendorRepositoryInterface
    {
        return $this->vendorRepository;
    }

    /**
     * Create a vendor, resolving a unique slug from the translated name and
     * uploading the logo (if provided) inside a single transaction.
     *
     * DATA-002: the upload happens before the row is created, so a failed
     * create/commit would otherwise leave the newly uploaded object orphaned
     * in storage (SQL rollback cannot undo an S3 write). The uploaded key is
     * tracked and explicitly removed if the transaction throws.
     *
     * @throws Exception
     */
    public function createOne(array $data): Model
    {
        $uploadedLogo = null;

        try {
            return DB::transaction(function () use (&$data, &$uploadedLogo) {
                if (request()->hasFile('logo')) {
                    $uploadedLogo = $this->uploadFile(request()->file('logo'), Vendor::FILES_DIRECTORY);
                    $data['logo'] = $uploadedLogo;
                }

                // Slug lives on the base table; derive it from the default-locale name
                // when not explicitly provided.
                $data['slug'] = $data['slug'] ?? $this->generateUniqueSlug($this->resolveName($data));

                $vendor = $this->vendorRepository->createOne($data);

                if (! $vendor) {
                    throw new Exception(__('basemodule::app.create-failed'));
                }

                return $vendor;
            });
        } catch (Exception $e) {
            if ($uploadedLogo !== null) {
                $this->deleteFile($uploadedLogo);
            }

            throw $e;
        }
    }

    /**
     * DATA-002: uploads the replacement logo first (leaving the old object
     * intact) and only deletes the old object via DB::afterCommit() — after
     * the row referencing the new path has actually committed. A failed
     * transaction removes the orphaned new upload instead of leaving it
     * untracked, and never leaves a committed row pointing at a deleted file.
     *
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        $oldLogo = null;
        $newLogo = null;

        try {
            return DB::transaction(function () use (&$data, $id, &$oldLogo, &$newLogo) {
                $vendor = $this->vendorRepository->lockById($id);

                if (request()->hasFile('logo')) {
                    $oldLogo = $vendor->logo;
                    $newLogo = $this->uploadFile(request()->file('logo'), Vendor::FILES_DIRECTORY);
                    $data['logo'] = $newLogo;
                }

                $updated = $this->vendorRepository->updateOne($data, $id);

                if (! $updated) {
                    throw new Exception(__('basemodule::app.update-failed'));
                }

                if ($oldLogo !== null) {
                    DB::afterCommit(fn () => $this->deleteFile($oldLogo));
                }

                return true;
            });
        } catch (Exception $e) {
            if ($newLogo !== null) {
                $this->deleteFile($newLogo);
            }

            throw $e;
        }
    }

    /**
     * Delete a vendor and clean up its logo (fileFields() is empty, so the
     * base repository cannot remove the logo automatically).
     *
     * DATA-002: the object is removed only via DB::afterCommit() — after the
     * row delete has actually committed — instead of before, so a failed
     * delete never leaves a still-referenced row pointing at a missing file.
     *
     * @throws Exception
     */
    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $vendor = $this->vendorRepository->lockById($id);
            if ($this->vendorRepository->hasRetainedBusinessRecords($id)) {
                throw ValidationException::withMessages(['vendor' => __('vendor::app.admin.vendors.delete-retained-records')]);
            }
            $logo = $vendor->logo;

            $deleted = $this->vendorRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            if ($logo) {
                DB::afterCommit(fn () => $this->deleteFile($logo));
            }

            return true;
        });
    }

    public function findBySlug(string $slug)
    {
        $vendor = $this->vendorRepository->findBySlug($slug);

        if (! $vendor) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $vendor;
    }

    public function toggleIsActive(int $id): bool
    {
        return DB::transaction(fn (): bool => $this->vendorRepository->toggleIsActive($id), 3);
    }

    public function listApprovedForTenant(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        int $perPage = 15,
        array $withCount = []
    ) {
        return $this->vendorRepository
            ->listApprovedForTenant($tenantId, $filters, $with, $selected, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findOneApprovedForTenant(int $id, int $tenantId, array $with = []): Vendor
    {
        $vendor = $this->vendorRepository->findApprovedForTenant($id, $tenantId, $with);

        if (! $vendor) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $vendor;
    }

    public function findBySlugApprovedForTenant(string $slug, int $tenantId, array $with = []): Vendor
    {
        $vendor = $this->vendorRepository->findApprovedBySlugForTenant($slug, $tenantId, $with);

        if (! $vendor) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $vendor;
    }

    /**
     * Queue the vendors XLSX export on the `exports` queue (PERF-001) and
     * return a job identifier for status/download polling instead of
     * generating the workbook inline.
     */
    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null): array
    {
        try {
            $estimatedCount = $this->vendorRepository->getVendorsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('vendor::app.export.no_vendors_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $job = new VendorExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => VendorExportJobType::EXPORT->value,
                'status' => VendorExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'filters_snapshot' => $filters,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateVendorsExportJob::dispatch($job->public_id);

            return [
                'success' => true,
                'message' => __('vendor::app.export.job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'estimated_count' => $estimatedCount,
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendor::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Retrieve the status (and, once completed, a download reference) of a
     * previously queued export/import-preview job. Scoped to the requesting
     * platform admin so no other admin can read a job that is not theirs.
     */
    public function showExportJob(string $publicId, ?int $requesterId, VendorExportJobType $expectedType = VendorExportJobType::EXPORT): array
    {
        $job = $this->spreadsheets->owned(VendorExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== $expectedType) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status === VendorExportJobStatus::COMPLETED && $job->isExpired()) {
            return [
                'success' => false,
                'message' => __('vendor::app.export.job_expired'),
                'errors' => [],
            ];
        }

        $data = [
            'job_id' => $job->public_id,
            'status' => $job->status->name,
            'requested_at' => $job->requested_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->status === VendorExportJobStatus::COMPLETED) {
            $data['expires_at'] = $job->expires_at;
            $data[$job->type === VendorExportJobType::EXPORT ? 'row_count' : 'preview'] =
                $job->type === VendorExportJobType::EXPORT ? $job->row_count : $job->stats_snapshot;
        }

        if ($job->status === VendorExportJobStatus::FAILED) {
            $data['error'] = $job->error_message;
        }

        return [
            'success' => true,
            'message' => __('vendor::app.export.job_status_retrieved'),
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
        $job = $this->spreadsheets->owned(VendorExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== VendorExportJobType::EXPORT) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status !== VendorExportJobStatus::COMPLETED) {
            return [
                'success' => false,
                'message' => __('vendor::app.export.job_not_ready'),
                'errors' => [],
            ];
        }

        if ($job->isExpired() || ! Storage::disk($job->storage_disk)->exists($job->file_path)) {
            return [
                'success' => false,
                'message' => __('vendor::app.export.job_expired'),
                'errors' => [],
            ];
        }

        return [
            'success' => true,
            'message' => __('vendor::app.export.job_status_retrieved'),
            'disk' => $job->storage_disk,
            'path' => $job->file_path,
            'file_name' => 'vendors_export_'.$job->public_id.'.xlsx',
        ];
    }

    /**
     * Dispatch the vendor import job onto the named `imports` queue
     * (REQ-030-style convention: bulk imports never run on the default queue).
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
            ImportVendorsJob::dispatch($filePath, $chunkSize, $jobId, $override, Auth::guard('admin-api')->id())
                ->onQueue((string) config('vendor.queues.imports', 'imports'));

            return [
                'success' => true,
                'message' => __('vendor::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendor::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Queue the import dry-run preview on the `imports` queue (PERF-001)
     * instead of parsing the whole workbook inline, and return a job
     * identifier for status polling.
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true, ?int $requesterId = null): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            $job = new VendorExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => VendorExportJobType::IMPORT_PREVIEW->value,
                'status' => VendorExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateVendorsImportPreviewJob::dispatch($job->public_id, $filePath, $chunkSize, $override);

            return [
                'success' => true,
                'message' => __('vendor::app.import.preview_job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            if (isset($filePath) && ! ($job->exists ?? false)) {
                Storage::disk('local')->delete($filePath);
            }

            return [
                'success' => false,
                'message' => __('vendor::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Resolve a displayable name from the translatable payload (default locale first).
     */
    private function resolveName(array $data): string
    {
        $locales = $data[app()->getLocale()] ?? null;
        if (is_array($locales) && ! empty($locales['name'])) {
            return $locales['name'];
        }

        foreach (['en', 'ar'] as $locale) {
            if (isset($data[$locale]['name']) && $data[$locale]['name']) {
                return $data[$locale]['name'];
            }
        }

        return 'vendor';
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'vendor';
        $slug = $base;
        $counter = 1;

        while ($this->vendorRepository->findBySlug($slug)) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'vendor::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'vendor_imports';
    }
}
