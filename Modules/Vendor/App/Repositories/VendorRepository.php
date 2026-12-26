<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use App\Support\CatalogSearchText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Enums\CommerceMode;
use Modules\Vendor\App\Contracts\VendorRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;

class VendorRepository extends CustomBaseRepository implements VendorRepositoryInterface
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

    public function isActive(int $id): bool
    {
        return $this->model->newQuery()->whereKey($id)->where('is_active', 1)->exists();
    }

    public function lockById(int $id): Vendor
    {
        return $this->model->newQuery()->lockForUpdate()->findOrFail($id);
    }

    public function hasRetainedBusinessRecords(int $id): bool
    {
        foreach (['tenant_vendors', 'vendor_admins', 'vendor_admin_invites', 'vendor_documents', 'vendor_payout_accounts', 'products', 'orders', 'order_items',
            'settlements', 'payouts', 'marketplace_service_cases', 'marketplace_policy_acceptances'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('vendor_id', $id)->exists()) {
                return true;
            }
        }

        return false;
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
        $query = $this->publicVendors($tenantId);
        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $search = mb_substr(trim($search), 0, 100);
            $arabic = preg_match('/\p{Arabic}/u', $search) === 1;
            $terms = $arabic ? preg_split('/\s+/u', trim(CatalogSearchText::normalize($search)), 6, PREG_SPLIT_NO_EMPTY) : [$search];
            if (! $terms || $terms === ['']) {
                $query->whereRaw('1 = 0');
            }
            foreach ($terms ?: [] as $word) {
                $term = CatalogSearchText::containsPattern($word);
                $query->where(fn (Builder $match) => $match
                    ->whereRaw(CatalogSearchText::column('vendors.slug', $arabic)." LIKE ? ESCAPE '!'", [$term])
                    ->orWhereHas('translations', fn (Builder $names) => $names
                        ->whereRaw(CatalogSearchText::column('vendor_translations.name', $arabic)." LIKE ? ESCAPE '!'", [$term])));
            }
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

        return $query->orderBy('id');
    }

    /**
     * Find a vendor by ID scoped to the storefront of a resolved tenant
     * (TENANCY-001): active AND approved for that tenant. Returns null → 404,
     * never 403 — this must not distinguish "exists elsewhere" from "missing".
     */
    public function findApprovedForTenant(int $id, int $tenantId, array $with = []): ?Vendor
    {
        return $this->publicVendors($tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * Find a vendor by slug scoped to the storefront of a resolved tenant
     * (TENANCY-001). Same visibility rule as findApprovedForTenant().
     */
    public function findApprovedBySlugForTenant(string $slug, int $tenantId, array $with = []): ?Vendor
    {
        return $this->publicVendors($tenantId)
            ->where('slug', $slug)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    public function publicVendors(int $tenantId): Builder
    {
        $query = $this->model->newQuery()->where('is_active', 1)
            ->whereHas('tenantVendors', fn (Builder $link) => $link
                ->where('tenant_id', $tenantId)
                ->where('status', TenantVendorStatus::APPROVED->value));

        if (app(CommercePolicyInterface::class)->mode($tenantId) !== CommerceMode::MARKETPLACE
            || (app()->bound(EntitlementServiceInterface::class)
                && (! app(EntitlementServiceInterface::class)->marketplaceAllowed($tenantId)
                    || ! app(EntitlementServiceInterface::class)->canStartSales($tenantId)))) {
            $query->whereRaw('1 = 0');
        }

        return $query;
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
        $vendor = $this->lockById($id);

        return $vendor->update(['is_active' => ! $vendor->is_active]);
    }
}
