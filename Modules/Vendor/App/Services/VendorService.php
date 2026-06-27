<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\HandlesExcelImport;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\Exports\VendorsExport;
use Modules\Vendor\App\Imports\VendorsImportPreview;
use Modules\Vendor\App\Jobs\ImportVendorsJob;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Repositories\VendorRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VendorService extends BaseService implements VendorServiceInterface
{
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        protected VendorRepository $vendorRepository
    ) {
        $this->model = new Vendor;
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->vendorRepository;
    }

    /**
     * Create a vendor, resolving a unique slug from the translated name and
     * uploading the logo (if provided) inside a single transaction.
     *
     * @throws Exception
     */
    public function createOne(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            if (request()->hasFile('logo')) {
                $data['logo'] = $this->uploadFile(request()->file('logo'), Vendor::FILES_DIRECTORY);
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
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        return DB::transaction(function () use ($data, $id) {
            $vendor = $this->vendorRepository->findOrFail($id);

            if (request()->hasFile('logo')) {
                if ($vendor->logo) {
                    $this->deleteFile($vendor->logo);
                }
                $data['logo'] = $this->uploadFile(request()->file('logo'), Vendor::FILES_DIRECTORY);
            }

            $updated = $this->vendorRepository->updateOne($data, $id);

            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            return true;
        });
    }

    /**
     * Delete a vendor and clean up its logo (fileFields() is empty, so the
     * base repository cannot remove the logo automatically).
     *
     * @throws Exception
     */
    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $vendor = $this->vendorRepository->findOrFail($id);

            if ($vendor->logo) {
                $this->deleteFile($vendor->logo);
            }

            $deleted = $this->vendorRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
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
        return $this->vendorRepository->toggleIsActive($id);
    }

    /**
     * Export vendors directly and return a file download.
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000)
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

            $export = new VendorsExport($filters, $chunkSize);

            $fileName = 'vendors_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendor::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Dispatch the vendor import job.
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
            ImportVendorsJob::dispatch($filePath, $chunkSize, $jobId, $override);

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

    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            try {
                $import = new VendorsImportPreview($chunkSize, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('vendor::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (Exception $e) {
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
