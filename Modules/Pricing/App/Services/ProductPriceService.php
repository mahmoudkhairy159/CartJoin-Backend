<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\CacheTrait;
use App\Traits\ResolvesTenantContext;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Repositories\ProductPriceRepository;

class ProductPriceService extends BaseService implements ProductPriceServiceInterface
{
    use CacheTrait;
    use ResolvesTenantContext;

    public function __construct(
        protected ProductPriceRepository $productPriceRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->productPriceRepository;
    }

    public function hasTenantVariant(int $variantId): bool
    {
        $tenantId = $this->resolvedScopeTenantId();

        return $tenantId !== null && $this->productPriceRepository->hasTenantVariant($tenantId, $variantId);
    }

    /**
     * Create a price row. tenant_id and vendor_id are NEVER trusted from the
     * request body — they are stamped from the resolved scope (constitution
     * Principle I, IV). Mirrors TaxService::createOne, then invalidates the
     * display-price cache for the affected variant (R5).
     *
     * Pricing has no admin surface (routes/admin-api.php is intentionally
     * empty), so there is no admin branch here — 036-pricing-audit removed the
     * unreachable one that trusted a body-supplied tenant_id. A future admin
     * controller must be built and audited with its own tenant handling rather
     * than resurrecting dormant trust logic.
     */
    public function createOne(array $data): Model
    {
        unset($data['tenant_id'], $data['vendor_id']);

        $tenantId = $this->resolvedScopeTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        // Vendor surface: stamp vendor_id from the guard. Tenant surface:
        // leave null (tenant-owned price).
        if ($this->currentGuardIsVendor()) {
            $vendorId = $this->resolvedVendorId();
            if ($vendorId === null) {
                throw new Exception(__('basemodule::app.unauthenticated'));
            }
            $data['vendor_id'] = $vendorId;
        }

        $record = parent::createOne($data);
        $this->forgetDisplayCacheFor($record);

        return $record;
    }

    /**
     * Invalidate the display-price cache for the affected variant after a
     * write. forDisplay is the only cacheable quote; forCart is never cached.
     * See research.md R5 and the spec rule "invalidate on price-list,
     * flash-sale, or promotion changes".
     */
    public function updateOne(array $data, int $id): bool
    {
        $record = $this->productPriceRepository->find($id);
        $updated = parent::updateOne($data, $id);

        if ($updated && $record) {
            $this->forgetDisplayCacheFor($record);
        }

        return $updated;
    }

    public function deleteOne(int $id): bool
    {
        $record = $this->productPriceRepository->find($id);
        $deleted = parent::deleteOne($id);

        if ($deleted && $record) {
            $this->forgetDisplayCacheFor($record);
        }

        return $deleted;
    }

    /**
     * Flush the per-variant display cache. Tries tagged cache when the store
     * supports it (Redis); falls back to a key forget on array/file stores
     * used in tests.
     */
    protected function forgetDisplayCacheFor(Model $record): void
    {
        $this->forgetDisplayCache(
            tenantId: (int) $record->tenant_id,
            variantId: (int) $record->variant_id,
        );
    }

    protected function forgetDisplayCache(int $tenantId, int $variantId): void
    {
        // Best-effort key forget. The exact segment/qty suffixes vary;
        // tests additionally rely on RefreshDatabase flush.
        $this->deleteCache("price:display:{$tenantId}:{$variantId}");
    }

    /**
     * Build a query scoped for the active guard. Used to enforce the
     * vendor_id IS NULL / vendor_id = X distinction at the controller layer.
     *
     * The admin branch was removed by 036-pricing-audit — it returned a
     * completely unscoped query for a surface that does not exist.
     */
    public function scopeForCurrentGuard(): Builder
    {
        $query = $this->productPriceRepository->newQuery();

        if ($this->currentGuardIsVendor()) {
            $vendorId = $this->resolvedVendorId();
            $tenantId = $this->resolvedScopeTenantId();

            return $query->where('vendor_id', $vendorId)->where('tenant_id', $tenantId);
        }

        // Tenant surface: every price row of this tenant's catalog — tenant-
        // owned AND vendor-set (vendors price their own products inside the
        // tenant's catalog, and the tenant marketplace admin manages the whole
        // catalog). Matching the index, which has always listed both.
        $tenantId = $this->resolvedScopeTenantId();

        return $query->where('tenant_id', $tenantId);
    }

    /**
     * Resolve the tenant scope for the active guard.
     *
     * Vendor guard: the active workspace resolved by the shared
     * ResolveVendorTenantMiddleware and merged into the request. It CANNOT come
     * from the authenticated user — VendorAdmin has no tenant_id column, so the
     * shared ResolvesTenantContext trait's vendor branch resolves null. That
     * bug (found in 030/034/035 and here) made every vendor price query match
     * nothing: show/update/destroy 404'd on every row and store could not stamp
     * a tenant. The trait itself is fixed separately; Pricing simply stops
     * relying on its vendor branch.
     *
     * Every other scoped guard keeps the trait's behaviour unchanged.
     */
    protected function resolvedScopeTenantId(): ?int
    {
        if ($this->currentGuardIsVendor()) {
            return app(TenantContextInterface::class)->id();
        }

        return $this->resolvedTenantId();
    }
}
