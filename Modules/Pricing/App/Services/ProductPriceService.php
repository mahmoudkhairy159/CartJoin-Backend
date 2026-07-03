<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Repositories\ProductPriceRepository;
use Modules\Pricing\App\Traits\ResolvesTenantContext;

class ProductPriceService extends BaseService implements ProductPriceServiceInterface
{
    use ResolvesTenantContext;

    public function __construct(
        protected ProductPriceRepository $productPriceRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->productPriceRepository;
    }

    /**
     * Create a price row. tenant_id and vendor_id are NEVER trusted from the
     * request body on scoped guards — they are stamped from auth context
     * (constitution Principle I, IV). Mirrors TaxService::createOne, then
     * invalidates the display-price cache for the affected variant (R5).
     */
    public function createOne(array $data): Model
    {
        if ($this->currentGuardIsAdmin()) {
            // Admin is global; request must supply a validated tenant_id.
            $record = parent::createOne($data);
            $this->forgetDisplayCacheFor($record);

            return $record;
        }

        unset($data['tenant_id'], $data['vendor_id']);

        $tenantId = $this->resolvedTenantId();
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
        // Tagged flush when supported (Redis/memcached).
        try {
            Cache::tags(["price:display:{$tenantId}"])->flush();

            return;
        } catch (\BadMethodCallException $e) {
            // Array/file/database stores don't support tags — fall through.
        }

        // Best-effort key forget for non-tagged stores. The exact segment/qty
        // suffixes vary; tests additionally rely on RefreshDatabase flush.
        Cache::forget("price:display:{$tenantId}:{$variantId}");
    }

    /**
     * Build a query scoped for the active guard. Used to enforce the
     * vendor_id IS NULL / vendor_id = X distinction at the controller layer.
     */
    public function scopeForCurrentGuard(): Builder
    {
        $query = $this->productPriceRepository->model->newQuery();

        if ($this->currentGuardIsVendor()) {
            $vendorId = $this->resolvedVendorId();
            $tenantId = $this->resolvedTenantId();

            return $query->where('vendor_id', $vendorId)->where('tenant_id', $tenantId);
        }

        if ($this->currentGuardIsAdmin()) {
            // Admin: global oversight — no implicit vendor filter.
            return $query;
        }

        // Tenant surface: tenant-owned prices only (vendor_id IS NULL).
        $tenantId = $this->resolvedTenantId();

        return $query->where('tenant_id', $tenantId)->whereNull('vendor_id');
    }
}
