<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\VendorAddress;

class VendorAddressRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return VendorAddress::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * List addresses for a specific vendor. Returns an unexecuted Builder so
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
     * Find an address scoped to a vendor. Returns null for cross-vendor access
     * (mapped to 404, never 403).
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): ?VendorAddress
    {
        return $this->model
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * List addresses scoped to a vendor AND a resolved tenant workspace
     * (Constitution Principle IV dual-scoping). `tenant_id` always comes from
     * the request-merged workspace set by `ResolveVendorTenantMiddleware`.
     * Includes the vendor's tenant-agnostic addresses (`tenant_id IS NULL`)
     * plus any explicitly scoped to the active tenant. Returns an unexecuted
     * Builder.
     */
    public function listByVendorAndTenantId(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model
            ->where('vendor_id', $vendorId)
            ->where(fn (Builder $q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))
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

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find an address scoped to a vendor AND a resolved tenant workspace
     * (Constitution Principle IV dual-scoping). An address belonging to
     * Tenant A is invisible when the active workspace is Tenant B, even
     * though both rows share the same `vendor_id`. Tenant-agnostic addresses
     * (`tenant_id IS NULL`) remain visible from any approved workspace.
     * Returns null → 404, never 403.
     */
    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): ?VendorAddress
    {
        return $this->model
            ->where('vendor_id', $vendorId)
            ->where(fn (Builder $q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * List addresses tied to a tenant's marketplace (either the address's
     * tenant_id matches, or the address's vendor is approved on the tenant via
     * tenant_vendors). Returns an unexecuted Builder.
     */
    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model
            ->filter($filters)
            ->where(function (Builder $q) use ($tenantId) {
                // Address explicitly scoped to this tenant...
                $q->where('tenant_id', $tenantId)
                    // ...or belongs to a vendor approved on this tenant.
                    ->orWhereIn('vendor_id', function ($sub) use ($tenantId) {
                        $sub->select('vendor_id')
                            ->from('tenant_vendors')
                            ->where('tenant_id', $tenantId)
                            ->where('status', TenantVendorStatus::fromKey('approved')->value);
                    });
            });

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
     * Find an address scoped to a tenant (same inclusion rule as listByTenantId).
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?VendorAddress
    {
        return $this->listByTenantId($tenantId, [], $with)
            ->where('id', $id)
            ->first();
    }
}
