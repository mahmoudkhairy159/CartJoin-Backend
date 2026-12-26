<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use App\Support\CatalogSearchText;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Contracts\VendorAddressRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Enums\VendorAddressType;
use Modules\Vendor\App\Models\VendorAddress;

class VendorAddressRepository extends CustomBaseRepository implements VendorAddressRepositoryInterface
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
     * List addresses tied to a tenant's marketplace: either the address is
     * explicitly scoped to this tenant, or the address is tenant-agnostic
     * (`tenant_id IS NULL`) AND its vendor is approved on this tenant via
     * `tenant_vendors` (TENANCY-002 — the global-address branch must require
     * a null tenant_id, otherwise a vendor approved on multiple tenants leaks
     * another tenant's explicitly-scoped address). Returns an unexecuted
     * Builder.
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
                    // ...or a tenant-agnostic address for a vendor approved on this tenant.
                    ->orWhere(function (Builder $global) use ($tenantId) {
                        $global->whereNull('tenant_id')
                            ->whereIn('vendor_id', function ($sub) use ($tenantId) {
                                $sub->select('vendor_id')
                                    ->from('tenant_vendors')
                                    ->where('tenant_id', $tenantId)
                                    ->where('status', TenantVendorStatus::fromKey('approved')->value);
                            });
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

    /**
     * List a vendor's storefront-visible addresses for a resolved tenant
     * (TENANCY-001): the vendor must be active and approved for the tenant,
     * and each address must be tenant-agnostic or explicitly scoped to that
     * tenant. Returns an unexecuted Builder.
     */
    public function listPublicByVendorForTenant(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->publicAddresses($tenantId)->where('vendor_id', $vendorId);
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        // The back-office search includes private phone numbers and account
        // details. Storefront matches must come from the displayed address.
        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $pattern = CatalogSearchText::containsPattern(mb_substr(trim($search), 0, 100));
            $query->where(fn (Builder $match) => $match
                ->whereRaw("LOWER(line1) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(line2) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(postal_code) LIKE ? ESCAPE '!'", [$pattern]));
        }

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
     * Find a single storefront-visible address by ID for a resolved tenant
     * (TENANCY-001). Same visibility rule as listPublicByVendorForTenant().
     * Returns null → 404, never 403.
     */
    public function findOnePublicForTenant(int $id, int $tenantId, array $with = []): ?VendorAddress
    {
        return $this->publicAddresses($tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    private function publicAddresses(int $tenantId): Builder
    {
        return $this->model->newQuery()
            ->whereIn('type', [VendorAddressType::OFFICE->value, VendorAddressType::RETURNS->value])
            ->where(fn (Builder $q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))
            ->whereIn('vendor_id', app(VendorRepository::class)->publicVendors($tenantId)->select('id'));
    }
}
