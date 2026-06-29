<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\VendorDocumentServiceInterface;
use Modules\Vendor\App\Enums\VendorDocumentStatus;
use Modules\Vendor\App\Models\VendorDocument;
use Modules\Vendor\App\Repositories\VendorDocumentRepository;

class VendorDocumentService extends BaseService implements VendorDocumentServiceInterface
{
    use UploadFileTrait;

    public function __construct(
        protected VendorDocumentRepository $vendorDocumentRepository
    ) {
        $this->model = new VendorDocument;
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->vendorDocumentRepository;
    }

    /**
     * Create a document (admin surface). Uploads the `path` file into the
     * `vendor-documents` directory inside a single transaction.
     *
     * @throws Exception
     */
    public function createOne(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            if (request()->hasFile('path')) {
                $data['path'] = $this->uploadFile(
                    request()->file('path'),
                    VendorDocument::FILES_DIRECTORY
                );
            }

            $document = $this->vendorDocumentRepository->createOne($data);

            if (! $document) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            return $document;
        });
    }

    /**
     * Create a document for a specific vendor (vendor-portal surface). The
     * `vendor_id` is forced from the authenticated vendor, never the body.
     *
     * @throws Exception
     */
    public function createForVendor(array $data, int $vendorId): VendorDocument
    {
        $data['vendor_id'] = $vendorId;

        return $this->createOne($data);
    }

    /**
     * Update a document. Replaces the file when a new one is uploaded and
     * deletes the previous one.
     *
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        return DB::transaction(function () use ($data, $id) {
            $document = $this->vendorDocumentRepository->getOneById($id);

            if (! $document) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            if (request()->hasFile('path')) {
                if ($document->path) {
                    $this->deleteFile($document->path);
                }
                $data['path'] = $this->uploadFile(
                    request()->file('path'),
                    VendorDocument::FILES_DIRECTORY
                );
            }

            $updated = $this->vendorDocumentRepository->updateOne($data, $id);

            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            return true;
        });
    }

    /**
     * Delete a document and remove its uploaded file.
     *
     * @throws Exception
     */
    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $document = $this->vendorDocumentRepository->getOneById($id);

            if (! $document) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            if ($document->path) {
                $this->deleteFile($document->path);
            }

            $deleted = $this->vendorDocumentRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            return true;
        });
    }

    /**
     * Approve a document (admin-only). Only flips `status`.
     *
     * @throws Exception when the document is not found
     */
    public function approve(int $id): VendorDocument
    {
        return $this->setStatus($id, VendorDocumentStatus::APPROVED);
    }

    /**
     * Reject a document (admin-only). Only flips `status`.
     *
     * @throws Exception when the document is not found
     */
    public function reject(int $id): VendorDocument
    {
        return $this->setStatus($id, VendorDocumentStatus::REJECTED);
    }

    /**
     * Find a document scoped to a vendor (404 on cross-vendor).
     *
     * @throws Exception
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): VendorDocument
    {
        $document = $this->vendorDocumentRepository->findOneByVendorId($vendorId, $id, $with);

        if (! $document) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $document;
    }

    /**
     * List documents scoped to a vendor.
     */
    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorDocumentRepository
            ->listByVendorId($vendorId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    /**
     * Flip a document's status (admin-only path). Re-fetches the record and
     * applies the update, returning the fresh model.
     *
     * @throws Exception when the document is not found
     */
    protected function setStatus(int $id, VendorDocumentStatus $status): VendorDocument
    {
        $document = $this->vendorDocumentRepository->getOneById($id);

        if (! $document) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $document->update(['status' => $status->value]);

        return $document->fresh();
    }
}
