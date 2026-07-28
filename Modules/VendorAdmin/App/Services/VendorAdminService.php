<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use App\Support\ImportPreviewResponse;
use App\Traits\HandlesExcelImport;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Exports\VendorAdminsExport;
use Modules\VendorAdmin\App\Imports\VendorAdminsImportPreview;
use Modules\VendorAdmin\App\Jobs\ImportVendorAdminsJob;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Repositories\VendorAdminRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VendorAdminService extends BaseService implements VendorAdminServiceInterface
{
    use HandlesExcelImport;

    public function __construct(
        private readonly VendorAdminRepository $vendorAdminRepository
    ) {
        $this->model = new VendorAdmin;
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->vendorAdminRepository;
    }

    public function listVendorAdmins(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorAdminRepository
            ->getAllVendorAdmins($vendorId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Keys pulled out of the validated payload and written to the 1:1
     * vendor_admin_profile row.
     */
    private function profileFields(): array
    {
        return ['preferred_locale', 'bio', 'preferences', 'additional_information', 'date_of_birth', 'gender', 'nationality', 'national_id'];
    }

    /**
     * Keys pulled out of the validated payload and written to the 1:1
     * vendor_admin_address row.
     */
    private function addressFields(): array
    {
        return ['type', 'label', 'phone', 'address', 'latitude', 'longitude', 'city_id', 'state_id', 'country_id', 'postal_code'];
    }

    /**
     * Pull the `profile` sub-array out of the payload, returning the remaining
     * admin-only data by reference and the profile data by value.
     */
    private function extractProfileData(array &$data): array
    {
        $nested = is_array($data['profile'] ?? null) ? $data['profile'] : [];

        unset($data['profile']);

        return array_intersect_key($nested, array_flip($this->profileFields()));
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

    /**
     * Create a vendor admin together with its optional 1:1 profile and address,
     * all inside a single transaction. The model hashes the password via mutator.
     *
     * @throws Exception
     */
    public function createOne(array $data): Model
    {
        $profileData = $this->extractProfileData($data);
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $profileData, $addressData) {
            $vendorAdmin = $this->vendorAdminRepository->createOne($data);

            if (! $vendorAdmin) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            if ($profileData !== []) {
                $vendorAdmin->profile()->create($profileData);
            }

            if ($addressData !== []) {
                // Vendor isolation: vendor_id is copied from the owning admin,
                // never the request body, so an address row can never escape its vendor.
                $vendorAdmin->address()->create(array_merge(
                    ['vendor_id' => $vendorAdmin->vendor_id],
                    $addressData
                ));
            }

            return $vendorAdmin->fresh(['profile', 'address']);
        });
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        $profileData = $this->extractProfileData($data);
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $profileData, $addressData, $id) {
            $vendorAdmin = $this->vendorAdminRepository->findOrFail($id);

            // An empty/null password means "leave unchanged".
            if (empty($data['password'])) {
                unset($data['password']);
            }

            $updated = $this->vendorAdminRepository->updateOne($data, $id);

            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            if ($profileData !== []) {
                $vendorAdmin->profile()->updateOrCreate(
                    ['admin_id' => $vendorAdmin->id],
                    $profileData
                );
            }

            if ($addressData !== []) {
                $vendorAdmin->address()->updateOrCreate(
                    ['admin_id' => $vendorAdmin->id],
                    array_merge(['vendor_id' => $vendorAdmin->vendor_id], $addressData)
                );
            }

            return true;
        });
    }

    /**
     * Soft-remove a vendor admin (REQ-031-005).
     *
     * Admin/vendor-portal `destroy` now routes through
     * `VendorAdminRepository::deleteAccount()` (sets `deleted_by_user_at`),
     * the same constitution-preferred soft-removal pattern the self-service
     * Auth-module deletion path already uses — instead of the generic
     * hard-delete. The row is preserved so FK references and audit trails stay
     * valid.
     *
     * @throws Exception
     */
    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $deleted = $this->vendorAdminRepository->deleteAccount($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            return true;
        });
    }

    public function toggleIsActive(int $id): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->getOneById($id);

        if (! $vendorAdmin) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return (bool) $this->vendorAdminRepository->updateOne(['is_active' => ! $vendorAdmin->is_active], $id);
    }

    public function deactivateAdmin(int $id): bool
    {
        return $this->vendorAdminRepository->deactivateAdmin($id);
    }

    /**
     * Restore a soft-removed vendor admin account (REQ-031-006).
     *
     * Routes through `VendorAdminRepository::restoreAccount()`, which clears the
     * `deleted_by_user_at` soft-removal marker (the previously-dead-code method
     * that does exactly this) — in addition to reactivating `is_active`. Before
     * this fix the restore endpoint only set `is_active = 1` and left
     * `deleted_by_user_at` set, so a "restored" account was never genuinely
     * restored.
     */
    public function restoreVendorAdminAccount(int $id): mixed
    {
        $vendorAdmin = $this->vendorAdminRepository->restoreAccount($id);

        return $vendorAdmin->update(['is_active' => 1]);
    }

    /**
     * Export vendor admins directly and return a file download.
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->vendorAdminRepository->getVendorAdminsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('vendoradmin::app.export.no_vendor_admins_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new VendorAdminsExport($filters, $chunkSize);
            $fileName = 'vendor_admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendoradmin::app.export.failed_to_start'),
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
            ImportVendorAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override);

            return [
                'success' => true,
                'message' => __('vendoradmin::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendoradmin::app.import.failed_to_start'),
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
                $import = new VendorAdminsImportPreview($chunkSize, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('vendoradmin::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendoradmin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'vendoradmin::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'vendor_admin_imports';
    }
}
