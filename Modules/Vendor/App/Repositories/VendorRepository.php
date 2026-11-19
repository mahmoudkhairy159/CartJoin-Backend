<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;

class VendorRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Vendor::class;
    }

    /**
     * Opt out of the base repository's automatic file-field handling on
     * create/update; logo upload is handled explicitly in the service.
     */
    public function fileFields(): array
    {
        return [];
    }

    public function existsById(int $id): bool
    {
        return $this->model->newQuery()->where('id', $id)->exists();
    }

    public function findBySlug(string $slug): ?Vendor
    {
        return $this->model->where('slug', $slug)->first();
    }

    /**
     * List vendors visible on the storefront of a resolved tenant (TENANCY-001):
     * active AND with an `approved` `tenant_vendors` relationship for that
     * tenant. Returns an unexecuted Builder so the caller can paginate.
     */
    public function listApprovedForTenant(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = []
    ): Builder {
        $query = $this->model
            ->where('is_active', 1)
            ->whereHas('tenantVendors', fn (Builder $q) => $q
                ->where('tenant_id', $tenantId)
                ->where('status', TenantVendorStatus::APPROVED->value))
            ->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query;
    }

    /**
     * Find a vendor by ID scoped to the storefront of a resolved tenant
     * (TENANCY-001): active AND approved for that tenant. Returns null → 404,
     * never 403 — this must not distinguish "exists elsewhere" from "missing".
     */
    public function findApprovedForTenant(int $id, int $tenantId, array $with = []): ?Vendor
    {
        return $this->model
            ->where('id', $id)
            ->where('is_active', 1)
            ->whereHas('tenantVendors', fn (Builder $q) => $q
                ->where('tenant_id', $tenantId)
                ->where('status', TenantVendorStatus::APPROVED->value))
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * Find a vendor by slug scoped to the storefront of a resolved tenant
     * (TENANCY-001). Same visibility rule as findApprovedForTenant().
     */
    public function findApprovedBySlugForTenant(string $slug, int $tenantId, array $with = []): ?Vendor
    {
        return $this->model
            ->where('slug', $slug)
            ->where('is_active', 1)
            ->whereHas('tenantVendors', fn (Builder $q) => $q
                ->where('tenant_id', $tenantId)
                ->where('status', TenantVendorStatus::APPROVED->value))
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    public function getVendorsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    public function toggleIsActive(int $id): bool
    {
        $vendor = $this->model->findOrFail($id);

        return $vendor->update(['is_active' => ! $vendor->is_active]);
    }
}
