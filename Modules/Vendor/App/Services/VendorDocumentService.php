<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Support\ApiPagination;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\VendorDocumentRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorDocumentServiceInterface;
use Modules\Vendor\App\Enums\VendorDocumentStatus;
use Modules\Vendor\App\Models\VendorDocument;

class VendorDocumentService extends BaseService implements VendorDocumentServiceInterface
{
    use UploadFileTrait;

    public function __construct(
        protected VendorDocumentRepositoryInterface $vendorDocumentRepository
    ) {
        $this->model = new VendorDocument;
    }

    protected function getRepository(): VendorDocumentRepositoryInterface
    {
        return $this->vendorDocumentRepository;
    }

    /**
     * Create a document (admin surface). Uploads the `path` file into the
     * `vendor-documents` directory inside a single transaction.
     *
     * DATA-002: the affected files are compliance documents (licenses, tax
     * certificates, bank statements, IDs) — a failed create must not leave
     * the uploaded object orphaned in storage. The uploaded key is tracked
     * and explicitly removed if the transaction throws.
     *
     * @throws Exception
     */
    public function createOne(array $data): Model
    {
        $uploadedPath = null;

        try {
            return DB::transaction(function () use (&$data, &$uploadedPath) {
                $data['status'] = isset($data['status']) ? (int) $data['status'] : VendorDocumentStatus::PENDING->value;
                $this->validateVerification($data);
                if (request()->hasFile('path')) {
                    $uploadedPath = $this->uploadFile(
                        request()->file('path'),
                        VendorDocument::FILES_DIRECTORY.'/'.(int) $data['vendor_id']
                    );
                    $data['path'] = $uploadedPath;
                }

                $document = $this->vendorDocumentRepository->createOne($data);

                if (! $document) {
                    throw new Exception(__('basemodule::app.create-failed'));
                }

                $this->audit('vendor_document.created', $document);

                return $document;
            });
        } catch (Exception $e) {
            if ($uploadedPath !== null) {
                $this->deleteFile($uploadedPath);
            }

            throw $e;
        }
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
        $data['status'] = VendorDocumentStatus::PENDING->value;

        return $this->createOne($data);
    }

    /**
     * Update a document. Replaces the file when a new one is uploaded and
     * deletes the previous one.
     *
     * DATA-002: the replacement is uploaded first (the old object stays
     * available), and the old object is deleted only via DB::afterCommit() —
     * after the row referencing the new path has actually committed. A
     * failed transaction removes the orphaned new upload instead of leaving
     * it untracked, and never leaves a committed row pointing at a deleted
     * compliance document.
     *
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        $oldPath = null;
        $newPath = null;

        try {
            return DB::transaction(function () use (&$data, $id, &$oldPath, &$newPath) {
                $document = $this->vendorDocumentRepository->lockForReview($id);

                if (! $document) {
                    throw new Exception(__('basemodule::app.not-found'));
                }

                if (isset($data['vendor_id']) && (int) $data['vendor_id'] !== (int) $document->vendor_id) {
                    throw ValidationException::withMessages(['vendor_id' => __('vendor::operations.document-vendor-immutable')]);
                }
                $expiryChanged = array_key_exists('expires_on', $data)
                    && ($data['expires_on'] ?: null) !== $document->expires_on?->toDateString();
                $typeChanged = isset($data['type']) && (int) $data['type'] !== $document->type->value;
                if ((request()->hasFile('path') || $expiryChanged || $typeChanged) && ! array_key_exists('status', $data)) {
                    $data['status'] = VendorDocumentStatus::PENDING->value;
                }
                $this->validateVerification($data, $document);

                if (request()->hasFile('path')) {
                    $oldPath = $document->path;
                    $newPath = $this->uploadFile(
                        request()->file('path'),
                        VendorDocument::FILES_DIRECTORY.'/'.(int) $document->vendor_id
                    );
                    $data['path'] = $newPath;
                }

                $updated = $this->vendorDocumentRepository->updateOne($data, $id);

                if (! $updated) {
                    throw new Exception(__('basemodule::app.update-failed'));
                }

                if ($oldPath !== null) {
                    DB::afterCommit(fn () => $this->deleteFile($oldPath));
                }

                $this->audit('vendor_document.updated', $document->fresh(), ['previous_status' => $document->status->value]);

                return true;
            });
        } catch (Exception $e) {
            if ($newPath !== null) {
                $this->deleteFile($newPath);
            }

            throw $e;
        }
    }

    /**
     * Delete a document and remove its uploaded file.
     *
     * DATA-002: the object is removed only via DB::afterCommit() — after the
     * row delete has actually committed — instead of before, so a failed
     * delete never leaves a still-referenced row pointing at a missing
     * compliance document.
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

            $path = $document->path;

            $deleted = $this->vendorDocumentRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            $this->audit('vendor_document.deleted', $document);

            if ($path) {
                DB::afterCommit(fn () => $this->deleteFile($path));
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
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Flip a document's status (admin-only path). Re-fetches the record and
     * applies the update, returning the fresh model.
     *
     * @throws Exception when the document is not found
     */
    protected function setStatus(int $id, VendorDocumentStatus $status): VendorDocument
    {
        return DB::transaction(function () use ($id, $status): VendorDocument {
            $document = $this->vendorDocumentRepository->lockForReview($id);
            $this->validateVerification(['status' => $status->value], $document);
            $previous = $document->status;
            $this->vendorDocumentRepository->updateStatus($document, ['status' => $status->value]);
            if ($previous !== $status) {
                $this->audit('vendor_document.reviewed', $document, ['previous_status' => $previous->value]);
            }

            return $document->fresh();
        });
    }

    private function audit(string $event, VendorDocument $document, array $details = []): void
    {
        $actor = Auth::guard('admin-api')->user() ?? Auth::guard('vendor-api')->user();
        app(AuditLogServiceInterface::class)->recordTransactional(null, $event, $document, $details + [
            'vendor_id' => (int) $document->vendor_id,
            'status' => $document->status->value,
            'type' => $document->type->value,
            'expires_on' => $document->expires_on?->toDateString(),
        ], $actor);
    }

    private function validateVerification(array $data, ?VendorDocument $document = null): void
    {
        $status = $data['status'] ?? $document?->status ?? VendorDocumentStatus::PENDING;
        $status = $status instanceof VendorDocumentStatus ? $status->value : (int) $status;
        $expiry = array_key_exists('expires_on', $data) ? $data['expires_on'] : $document?->expires_on;
        if ($status === VendorDocumentStatus::APPROVED->value && $expiry !== null
            && Carbon::parse($expiry, 'UTC')->toDateString() < now('UTC')->toDateString()) {
            throw ValidationException::withMessages(['expires_on' => __('vendor::operations.document-expired')]);
        }
    }
}
