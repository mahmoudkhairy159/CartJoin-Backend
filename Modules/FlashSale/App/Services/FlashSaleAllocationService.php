<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus as Status;
use Modules\FlashSale\App\Exceptions\FlashSaleCapacityUnavailable;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Repositories\FlashSaleAllocationRepository;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\User\App\Models\User;

final class FlashSaleAllocationService implements FlashSaleAllocationInterface
{
    public function __construct(
        private readonly FlashSaleAllocationRepository $allocations,
        private readonly FeatureReleaseServiceInterface $releases,
    ) {}

    public function enabledForTenant(int $tenantId): bool
    {
        return $this->releases->allows($tenantId);
    }

    public function reservedQuantities(int $tenantId, array $enrollmentIds): array
    {
        return $this->allocations->heldInTenant($tenantId)->whereIn('flash_sale_product_id', $enrollmentIds)
            ->selectRaw('flash_sale_product_id, SUM(quantity) as reserved_quantity')->groupBy('flash_sale_product_id')
            ->pluck('reserved_quantity', 'flash_sale_product_id')->map(fn ($quantity): int => (int) $quantity)->all();
    }

    public function buyerQuantity(int $tenantId, int $enrollmentId, int $userId): int
    {
        return (int) $this->allocations->inTenant($tenantId)->where('user_id', $userId)
            ->where('flash_sale_product_id', $enrollmentId)->where('status', '!=', Status::RELEASED->value)->sum('quantity');
    }

    public function reserve(int $tenantId, int $orderId, int $orderItemId, int $enrollmentId, int $variantId, int $userId, int $quantity, int $currencyId, string $salePrice, string $discountAmount, DateTimeInterface $evaluatedAt): void
    {
        DB::transaction(function () use ($tenantId, $orderId, $orderItemId, $enrollmentId, $variantId, $userId, $quantity, $currencyId, $salePrice, $discountAmount, $evaluatedAt): void {
            $this->lockTenant($tenantId);
            $current = $this->allocations->inTenant($tenantId)->where('order_item_id', $orderItemId)->first();
            if ($current !== null) {
                if ((int) $current->order_id !== $orderId || (int) $current->flash_sale_product_id !== $enrollmentId
                    || (int) $current->user_id !== $userId || $current->quantity !== $quantity || $current->status === Status::RELEASED) {
                    throw new FlashSaleCapacityUnavailable($variantId, 'campaign_unavailable');
                }

                return;
            }
            if (! $this->enabledForTenant($tenantId)) {
                throw new FlashSaleCapacityUnavailable($variantId, 'campaign_unavailable');
            }

            $saleId = FlashSaleProduct::query()->where('tenant_id', $tenantId)->whereKey($enrollmentId)->value('flash_sale_id');
            $sale = FlashSale::query()->where('tenant_id', $tenantId)->whereKey($saleId)
                ->liveAt($evaluatedAt)->lockForUpdate()->first();
            $product = $sale === null ? null : FlashSaleProduct::query()->where('tenant_id', $tenantId)->whereKey($enrollmentId)
                ->where('flash_sale_id', $sale->id)
                ->where('variant_id', $variantId)->where('is_active', 1)->whereNull('archived_at')
                ->withCurrentVendorApproval()
                ->whereHas('variant', fn ($variant) => $variant->where('tenant_id', $tenantId)->where('is_active', 1)
                    ->whereHas('product', fn ($product) => $product->where('tenant_id', $tenantId)->published()))
                ->lockForUpdate()->first();
            if (! $product || $quantity < 1 || bccomp((string) $product->sale_price, $salePrice, 2) !== 0) {
                throw new FlashSaleCapacityUnavailable($variantId, 'campaign_unavailable');
            }

            $reserved = $this->reservedQuantities($tenantId, [$enrollmentId])[$enrollmentId] ?? 0;
            if ($product->stock_limit !== null && $reserved + $product->sold_count + $quantity > $product->stock_limit) {
                throw new FlashSaleCapacityUnavailable($variantId, 'quantity_exceeds_remaining');
            }
            if ($product->per_buyer_limit !== null) {
                if (! User::query()->whereKey($userId)->where('is_guest', 0)->exists()) {
                    throw new FlashSaleCapacityUnavailable($variantId, 'sign_in_required');
                }
                if ($this->buyerQuantity($tenantId, $enrollmentId, $userId) + $quantity > $product->per_buyer_limit) {
                    throw new FlashSaleCapacityUnavailable($variantId, 'buyer_limit_exceeded');
                }
            }

            $this->allocations->inTenant($tenantId)->create([
                'tenant_id' => $tenantId,
                'flash_sale_product_id' => $enrollmentId,
                'order_id' => $orderId,
                'order_item_id' => $orderItemId,
                'user_id' => $userId,
                'quantity' => $quantity,
                'currency_id' => $currencyId,
                'discount_amount' => $discountAmount,
                'vendor_proposal_id' => $product->vendor_proposal_id,
                'status' => Status::HELD,
                'expires_at' => now()->addMinutes((int) config('flashsale.allocation_ttl_minutes', 15)),
            ]);
        });
    }

    public function captureForOrder(int $tenantId, int $orderId): void
    {
        DB::transaction(function () use ($tenantId, $orderId): void {
            $this->lockTenant($tenantId);
            $rows = $this->allocations->inTenant($tenantId)->where('order_id', $orderId)
                ->orderBy('flash_sale_product_id')->orderBy('id')->lockForUpdate()->get();

            foreach ($rows as $allocation) {
                if ($allocation->status === Status::CAPTURED) {
                    continue;
                }
                if ($allocation->status === Status::RELEASED) {
                    throw new \DomainException('A released flash sale allocation cannot be captured.');
                }

                $updated = FlashSaleProduct::query()->where('tenant_id', $tenantId)
                    ->whereKey($allocation->flash_sale_product_id)->increment('sold_count', $allocation->quantity);
                if ($updated !== 1) {
                    throw new \DomainException('Flash sale enrollment missing at allocation capture.');
                }

                $allocation->update(['status' => Status::CAPTURED, 'expires_at' => null]);
                DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $orderId)
                    ->where('id', $allocation->order_item_id)->update(['flash_sale_counted_at' => now()]);
            }
        });
    }

    public function releaseForOrder(int $tenantId, int $orderId): void
    {
        DB::transaction(function () use ($tenantId, $orderId): void {
            $this->lockTenant($tenantId);
            $this->allocations->heldInTenant($tenantId)->where('order_id', $orderId)
                ->update(['status' => Status::RELEASED->value, 'expires_at' => null]);
        });
    }

    public function acceptCod(int $tenantId, array $orderIds): void
    {
        $this->allocations->inTenant($tenantId)->whereIn('order_id', $orderIds)->where('status', Status::HELD->value)
            ->update(['status' => Status::COD_ACCEPTED->value, 'expires_at' => null]);
    }

    public function extendForBankProof(int $tenantId, array $orderIds, DateTimeInterface $expiresAt): void
    {
        $this->allocations->inTenant($tenantId)->whereIn('order_id', $orderIds)->where('status', Status::HELD->value)
            ->update(['expires_at' => $expiresAt]);
    }

    public function hasExpiredHold(int $tenantId, array $orderIds, DateTimeInterface $evaluatedAt): bool
    {
        return $this->allocations->inTenant($tenantId)->whereIn('order_id', $orderIds)
            ->where('status', Status::HELD->value)->where('expires_at', '<=', $evaluatedAt)->exists();
    }

    public function hasHeldAllocations(int $tenantId, array $orderIds): bool
    {
        return $this->allocations->heldInTenant($tenantId)->whereIn('order_id', $orderIds)->exists();
    }

    public function dueOrderIds(int $tenantId, int $after, DateTimeInterface $evaluatedAt): array
    {
        return $this->allocations->inTenant($tenantId)->where('status', Status::HELD->value)
            ->where('expires_at', '<=', $evaluatedAt)->where('order_id', '>', $after)
            ->orderBy('order_id')->distinct()->limit(100)->pluck('order_id')->map(fn ($id): int => (int) $id)->all();
    }

    private function lockTenant(int $tenantId): void
    {
        $tenant = DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']);
        if ($tenant === null) {
            throw new \DomainException('Flash sale allocation tenant missing.');
        }
    }
}
