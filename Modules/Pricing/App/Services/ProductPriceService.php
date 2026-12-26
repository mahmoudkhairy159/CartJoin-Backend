<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use App\Traits\CacheTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Pricing\App\Contracts\ProductPriceScopeRepositoryInterface;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Exceptions\PriceVariantUnavailable;
use Modules\Pricing\App\Repositories\ProductPriceRepository;

class ProductPriceService extends BaseService implements ProductPriceServiceInterface
{
    use CacheTrait;
    use ResolvesTenantContext;

    public function __construct(
        protected ProductPriceRepository $productPriceRepository,
        private readonly ProductPriceScopeRepositoryInterface $scope,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->productPriceRepository;
    }

    public function hasPrice(int $id): bool
    {
        return $this->scope->price($this->tenantId(), $this->vendorId(), $id) !== null;
    }

    public function createOne(array $data): Model
    {
        $data['tenant_id'] = $this->tenantId();
        $data['vendor_id'] = $this->vendorId();

        $record = DB::transaction(function () use ($data) {
            $this->lockWorkspace($data['tenant_id'], $data['vendor_id']);
            $this->requireVariant($data['tenant_id'], $data['vendor_id'], (int) $data['variant_id']);

            return parent::createOne($data);
        }, 3);
        $this->forgetDisplayCacheFor($record);

        return $record;
    }

    public function updateOne(array $data, int $id): bool
    {
        unset($data['tenant_id'], $data['vendor_id']);
        $record = DB::transaction(function () use ($data, $id) {
            $record = $this->lockPrice($id);
            // Preserve the tier owner even when a tenant operator edits a seller's price.
            $variantId = (int) ($data['variant_id'] ?? $record->variant_id);
            $this->requireVariant((int) $record->tenant_id, $record->vendor_id, $variantId);
            parent::updateOne($data, $id);

            return $record;
        }, 3);

        $this->forgetDisplayCacheFor($record);
        if (isset($data['variant_id']) && (int) $data['variant_id'] !== (int) $record->variant_id) {
            $this->forgetDisplayCache((int) $record->tenant_id, (int) $data['variant_id']);
        }

        return true;
    }

    public function deleteOne(int $id): bool
    {
        $record = DB::transaction(function () use ($id) {
            $record = $this->lockPrice($id);
            parent::deleteOne($id);

            return $record;
        }, 3);
        $this->forgetDisplayCacheFor($record);

        return true;
    }

    private function lockPrice(int $id): Model
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();
        $this->lockWorkspace($tenantId, $vendorId);

        return $this->scope->price($tenantId, $vendorId, $id, lock: true) ?? throw new ModelNotFoundException;
    }

    private function lockWorkspace(int $tenantId, ?int $vendorId): void
    {
        if ($vendorId !== null && ! $this->scope->lockApprovedVendor($tenantId, $vendorId)) {
            throw new PriceVariantUnavailable;
        }
    }

    private function requireVariant(int $tenantId, ?int $vendorId, int $variantId): void
    {
        if (! $this->scope->lockVariant($tenantId, $vendorId, $variantId)) {
            throw new PriceVariantUnavailable;
        }
    }

    private function tenantId(): int
    {
        return $this->resolvedTenantId() ?? throw new AuthenticationException;
    }

    private function vendorId(): ?int
    {
        if (! $this->currentGuardIsVendor()) {
            return null;
        }

        return $this->resolvedVendorId() ?? throw new AuthenticationException;
    }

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
}
