<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleRepositoryInterface;
use Modules\FlashSale\App\Enums\FlashSaleProposalStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Models\FlashSaleProposal;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;

class FlashSaleProductService implements FlashSaleProductServiceInterface
{
    public function __construct(
        private readonly FeaturePolicyServiceInterface $policy,

        private readonly FeatureReleaseServiceInterface $features,

        private readonly FlashSaleProductRepositoryInterface $flashSaleProductRepository,
        private readonly FlashSaleRepositoryInterface $flashSaleRepository,
        private readonly FlashSaleAllocationInterface $allocations,
    ) {}

    public function getProductsByFlashSale(
        int $flashSaleId,
        array $filters = [],
        array $with = [],
        int $perPage = 15
    ): LengthAwarePaginator {
        $page = $this->flashSaleProductRepository
            ->getAll(array_merge($filters, ['flashSaleId' => $flashSaleId]), $with)
            ->where('flash_sale_id', $flashSaleId)
            ->paginate(ApiPagination::limit($perPage));
        $rows = $page->getCollection();
        if ($rows->isNotEmpty()) {
            $held = $this->allocations->reservedQuantities((int) $rows->first()->tenant_id, $rows->modelKeys());
            $page->through(fn (FlashSaleProduct $row) => $row->setAttribute('held_count', $held[$row->id] ?? 0));
        }

        return $page;
    }

    public function addProduct(FlashSale $flashSale, array $data): FlashSaleProduct
    {
        return $this->addProducts($flashSale, [$data])[0];
    }

    public function addProducts(FlashSale $flashSale, array $rows, bool $preview = false): array
    {
        return DB::transaction(function () use ($flashSale, $rows, $preview): array {
            $sale = $this->flashSaleRepository->lockSale($flashSale);
            $this->assertEditable($sale);
            $this->policy->assertAvailable((int) $sale->tenant_id, 'tenant.flash-sales.create');

            return array_map(fn (array $data) => $this->saveEnrollment($sale, $data, preview: $preview), $rows);
        }, 3);
    }

    public function updateProduct(FlashSale $flashSale, int $variantId, array $data): FlashSaleProduct
    {
        return DB::transaction(function () use ($flashSale, $variantId, $data): FlashSaleProduct {
            $sale = $this->flashSaleRepository->lockSale($flashSale);
            $this->assertEditable($sale);
            $row = $this->flashSaleProductRepository->enrollment($sale, $variantId);
            if ($row->vendor_proposal_id !== null) {
                throw ValidationException::withMessages(['variant_id' => __('flashsale::app.flash-sale-products.vendor-proposal-required')]);
            }

            return $this->saveEnrollment($sale, $data + ['variant_id' => $variantId], existing: $row);
        }, 3);
    }

    public function addApprovedVendorProduct(FlashSale $flashSale, array $data, int $vendorId): FlashSaleProduct
    {
        return DB::transaction(function () use ($flashSale, $data, $vendorId): FlashSaleProduct {
            $sale = $this->flashSaleRepository->lockSale($flashSale);
            $this->assertEditable($sale);
            $this->policy->assertAvailable((int) $sale->tenant_id, 'tenant.flash-sales.create');

            $existing = null;
            if (isset($data['existing_enrollment_id'])) {
                $existing = $this->flashSaleProductRepository->enrollment($sale, (int) $data['variant_id']);
                if ((int) $existing->id !== (int) $data['existing_enrollment_id']) {
                    throw (new ModelNotFoundException)->setModel(FlashSaleProduct::class);
                }
            }

            return $this->saveEnrollment($sale, $data, $vendorId, $existing);
        }, 3);
    }

    public function removeProduct(FlashSale $flashSale, int $variantId): bool
    {
        return $this->withdraw($flashSale, $variantId, null);
    }

    public function withdrawApprovedVendorProduct(FlashSale $flashSale, int $variantId, int $vendorId): bool
    {
        return $this->withdraw($flashSale, $variantId, $vendorId);
    }

    private function withdraw(FlashSale $flashSale, int $variantId, ?int $vendorId): bool
    {
        return DB::transaction(function () use ($flashSale, $variantId, $vendorId): bool {
            $sale = $this->flashSaleRepository->lockSale($flashSale);
            $row = $this->flashSaleProductRepository->enrollment($sale, $variantId);
            if ($vendorId !== null && ! $this->flashSaleProductRepository->proposal($sale, $variantId, $vendorId)->whereKey($row->vendor_proposal_id)->exists()) {
                throw (new ModelNotFoundException)->setModel(FlashSaleProduct::class);
            }

            if ($sale->isDraft() && $sale->published_at === null && $row->vendor_proposal_id === null && $row->sold_count === 0) {
                $this->flashSaleProductRepository->deleteEnrollment($row);
            } else {
                $row->fill(['archived_at' => $row->archived_at ?? now(), 'is_active' => false]);
                $this->flashSaleProductRepository->storeEnrollment($row);
            }

            return true;
        }, 3);
    }

    private function saveEnrollment(FlashSale $sale, array $input, ?int $vendorId = null, ?FlashSaleProduct $existing = null, bool $preview = false): FlashSaleProduct
    {
        $variantId = (int) $input['variant_id'];
        $variant = $this->flashSaleProductRepository->variant((int) $sale->tenant_id, $variantId);
        $product = $this->flashSaleProductRepository->product((int) $sale->tenant_id, (int) $variant->product_id, $vendorId !== null);
        $owner = $product->vendor_id === null ? null : (int) $product->vendor_id;
        if ($vendorId !== null && ($owner !== $vendorId || ! $variant->is_active)) {
            throw (new ModelNotFoundException)->setModel(FlashSaleProduct::class);
        }

        $updating = $existing !== null;
        $existing ??= $this->flashSaleProductRepository->inTenant((int) $sale->tenant_id)
            ->where('flash_sale_id', $sale->id)->where('variant_id', $variantId)->lockForUpdate()->first();
        if ($existing !== null && $existing->archived_at === null && ! $updating) {
            throw ValidationException::withMessages(['variant_id' => __('flashsale::app.flash-sale-products.already-exists')]);
        }
        if ($vendorId === null && ($owner !== null || $existing?->vendor_proposal_id !== null)) {
            throw ValidationException::withMessages(['variant_id' => __('flashsale::app.flash-sale-products.vendor-proposal-required')]);
        }
        if ($vendorId !== null) {
            $proposals = $this->flashSaleProductRepository->proposal($sale, $variantId, $vendorId);
            $approval = (clone $proposals)->whereKey($input['vendor_proposal_id'] ?? null)
                ->where('status', FlashSaleProposalStatus::PENDING)->exists();
            if (! $approval || ($existing?->vendor_proposal_id !== null && ! $proposals->whereKey($existing->vendor_proposal_id)->exists())) {
                throw (new ModelNotFoundException)->setModel(FlashSaleProposal::class);
            }
        }

        $data = Arr::only($input, ['sale_price', 'stock_limit', 'per_buyer_limit', 'is_active']);
        $row = $existing ?? new FlashSaleProduct([
            'flash_sale_id' => $sale->id,
            'tenant_id' => $sale->tenant_id,
            'variant_id' => $variantId,
            'is_active' => 1,
            'sold_count' => 0,
        ]);
        $reactivating = $row->archived_at !== null && (! empty($data['is_active']) || ! $updating);
        $row->fill($data);
        if ($reactivating) {
            $row->fill(['archived_at' => null, 'is_active' => $data['is_active'] ?? true]);
        }
        if ($vendorId !== null) {
            $row->forceFill(Arr::only($input, ['vendor_proposal_id', 'max_markdown_per_unit', 'allow_stacking']));
        }

        if ((! $row->exists || $row->is_active || $row->isDirty('sale_price'))
            && bccomp((string) $row->sale_price, (string) $variant->price, 2) >= 0) {
            throw ValidationException::withMessages(['sale_price' => __('flashsale::app.flash-sale-products.sale-price-must-be-lower')]);
        }
        if ($vendorId !== null && $row->max_markdown_per_unit !== null
            && bccomp(bcsub((string) $variant->price, (string) $row->sale_price, 2), $row->max_markdown_per_unit, 2) > 0) {
            throw ValidationException::withMessages(['sale_price' => __('flashsale::marketplace.invalid_markdown')]);
        }
        $reserved = $row->exists
            ? ($this->allocations->reservedQuantities((int) $sale->tenant_id, [(int) $row->id])[$row->id] ?? 0)
            : 0;
        if ($row->stock_limit !== null && $row->stock_limit < $row->sold_count + $reserved) {
            throw ValidationException::withMessages(['stock_limit' => __('flashsale::app.flash-sale-products.below-used-quantity')]);
        }
        if ($row->is_active && $row->archived_at === null && $sale->published_at !== null && $this->flashSaleRepository->overlappingVariant($sale, [$variantId]) !== null) {
            throw ValidationException::withMessages(['variant_id' => __('flashsale::app.flash-sales.overlap', ['variant' => $variantId])]);
        }
        if ($row->exists && $row->is_active && ($row->isDirty('is_active') || $row->isDirty('archived_at') || $row->isDirty(['sale_price', 'stock_limit', 'per_buyer_limit']))) {
            $this->policy->assertAvailable((int) $sale->tenant_id, 'tenant.flash-sales.create');
        }
        if ($sale->published_at !== null && $row->is_active && $row->archived_at === null
            && (! $row->exists || $row->isDirty(['is_active', 'archived_at'])
                || ($row->isDirty('sale_price') && bccomp((string) $row->sale_price, (string) $row->getOriginal('sale_price'), 2) < 0)
                || $this->raisesLimit($row, 'stock_limit') || $this->raisesLimit($row, 'per_buyer_limit'))) {
            $this->features->assertAvailable((int) $sale->tenant_id);
        }

        if (! $preview) {
            $this->flashSaleProductRepository->storeEnrollment($row);
        }

        return $row->setAttribute('held_count', $reserved);
    }

    private function raisesLimit(FlashSaleProduct $row, string $key): bool
    {
        $previous = $row->getOriginal($key);
        $next = $row->getAttribute($key);

        return $row->isDirty($key) && $previous !== null && ($next === null || (int) $next > (int) $previous);
    }

    private function assertEditable(FlashSale $sale): void
    {
        if (in_array($sale->phase(), ['ended', 'cancelled', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => __('flashsale::app.flash-sales.invalid-status-transition')]);
        }
    }

    public function incrementSoldCount(int $tenantId, int $flashSaleProductId, int $quantity): bool
    {
        if ($quantity < 1) {
            return false;
        }

        return $this->flashSaleProductRepository->incrementWithinLimit($tenantId, $flashSaleProductId, $quantity);
    }
}
