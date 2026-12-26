<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use App\Traits\ResolvesTenantContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Pricing\App\Contracts\ProductPriceRepositoryInterface;
use Modules\Pricing\App\Contracts\ProductPriceScopeRepositoryInterface;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Exceptions\PriceVariantUnavailable;

class ProductPriceService extends BaseService implements ProductPriceServiceInterface
{
    use ResolvesTenantContext;

    public function __construct(
        protected ProductPriceRepositoryInterface $productPriceRepository,
        private readonly ProductPriceScopeRepositoryInterface $scope,
    ) {}

    protected function getRepository(): ProductPriceRepositoryInterface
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

        return DB::transaction(function () use ($data): Model {
            $this->lockWorkspace($data['tenant_id'], $data['vendor_id']);
            $this->requireVariant($data['tenant_id'], $data['vendor_id'], (int) $data['variant_id']);

            return parent::createOne($data);
        }, 3);
    }

    public function updateOne(array $data, int $id): bool
    {
        unset($data['tenant_id'], $data['vendor_id']);

        return DB::transaction(function () use ($data, $id): bool {
            $record = $this->lockPrice($id);
            // Preserve the tier owner even when a tenant operator edits a seller's price.
            $variantId = (int) ($data['variant_id'] ?? $record->variant_id);
            $this->requireVariant((int) $record->tenant_id, $record->vendor_id, $variantId);

            return parent::updateOne($data, $id);
        }, 3);
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $this->lockPrice($id);

            return parent::deleteOne($id);
        }, 3);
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
}
