<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Models\VendorPayoutAccount;

class VendorPayoutAccountRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return VendorPayoutAccount::class;
    }

    /**
     * No file uploads on this model.
     */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * List payout accounts for a specific vendor. Returns an unexecuted Builder.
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
     * List payout accounts scoped to a vendor AND a resolved tenant workspace
     * (Constitution Principle IV dual-scoping). `tenant_id` always comes from
     * the request-merged workspace set by `ResolveVendorTenantMiddleware`,
     * never the body. Returns an unexecuted Builder.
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
            ->where('tenant_id', $tenantId)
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
     * Find a payout account scoped to a vendor. Returns null for cross-vendor
     * access (mapped to 404, never 403 — Principle I analogue).
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): ?VendorPayoutAccount
    {
        return $this->model
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * Find a payout account scoped to a vendor AND a resolved tenant workspace
     * (Constitution Principle IV dual-scoping). A payout account belonging to
     * Tenant A is invisible when the active workspace is Tenant B, even though
     * both rows share the same `vendor_id`. Returns null → 404, never 403.
     */
    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): ?VendorPayoutAccount
    {
        return $this->model
            ->where('vendor_id', $vendorId)
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * List payout accounts tied to a tenant's marketplace. Returns an
     * unexecuted Builder.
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
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);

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
     * Find a payout account scoped to a tenant. Returns null for cross-tenant
     * access (mapped to 404, never 403).
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?VendorPayoutAccount
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }
}
