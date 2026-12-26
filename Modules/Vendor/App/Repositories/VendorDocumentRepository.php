<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Contracts\VendorDocumentRepositoryInterface;
use Modules\Vendor\App\Models\VendorDocument;

class VendorDocumentRepository extends CustomBaseRepository implements VendorDocumentRepositoryInterface
{
    public function model(): string
    {
        return VendorDocument::class;
    }

    public function lockForReview(int $id): VendorDocument
    {
        return $this->model->newQuery()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * File upload is handled explicitly in the service (the `path` field is
     * resolved there before persistence), so opt out of the base repository's
     * automatic file-field handling.
     */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * List documents for a specific vendor. Returns an unexecuted Builder so
     * the caller can paginate.
     */
    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model->where('vendor_id', $vendorId)->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find a document scoped to a vendor. Returns null for cross-vendor access
     * (mapped to 404, never 403 — Principle I analogue).
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): ?VendorDocument
    {
        return $this->model
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    public function updateStatus(VendorDocument $record, array $changes): void
    {
        $this->updateStoredModel($record, $changes);
    }
}
