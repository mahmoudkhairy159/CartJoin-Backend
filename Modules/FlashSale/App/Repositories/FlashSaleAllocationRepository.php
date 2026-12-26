<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationRepositoryInterface;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus as Status;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleAllocation;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\User\App\Models\User;

final class FlashSaleAllocationRepository extends CustomBaseRepository implements FlashSaleAllocationRepositoryInterface
{
    public function model(): string
    {
        return FlashSaleAllocation::class;
    }

    public function inTenant(int $tenantId): Builder
    {
        return FlashSaleAllocation::query()->where('tenant_id', $tenantId);
    }

    public function heldInTenant(int $tenantId): Builder
    {
        return $this->inTenant($tenantId)->whereIn('status', [Status::HELD->value, Status::COD_ACCEPTED->value]);
    }

    public function lockTenant(int $tenantId): void
    {
        $tenant = DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']);
        if ($tenant === null) {
            throw new \DomainException('Flash sale allocation tenant missing.');
        }
    }

    public function lockLiveEnrollment(int $tenantId, int $enrollmentId, int $variantId, DateTimeInterface $evaluatedAt): ?FlashSaleProduct
    {
        $saleId = FlashSaleProduct::query()->where('tenant_id', $tenantId)->whereKey($enrollmentId)->value('flash_sale_id');
        $sale = FlashSale::query()->where('tenant_id', $tenantId)->whereKey($saleId)
            ->liveAt($evaluatedAt)->lockForUpdate()->first();

        return $sale === null ? null : FlashSaleProduct::query()->where('tenant_id', $tenantId)->whereKey($enrollmentId)
            ->where('flash_sale_id', $sale->id)
            ->where('variant_id', $variantId)->where('is_active', 1)->whereNull('archived_at')
            ->withCurrentVendorApproval()
            ->whereHas('variant', fn ($variant) => $variant->where('tenant_id', $tenantId)->where('is_active', 1)
                ->whereHas('product', fn ($product) => $product->where('tenant_id', $tenantId)->published()))
            ->lockForUpdate()->first();
    }

    public function registeredBuyer(int $userId): bool
    {
        return User::query()->whereKey($userId)->where('is_guest', 0)->exists();
    }

    public function hold(array $attributes): void
    {
        if (! (new FlashSaleAllocation($attributes))->save()) {
            throw new \DomainException('Flash sale allocation could not be held.');
        }
    }

    /** Run under the tenant and allocation locks in the capture transaction. */
    public function capture(FlashSaleAllocation $allocation): void
    {
        $quantity = (int) $allocation->quantity;
        $enrollment = FlashSaleProduct::query()->where('tenant_id', $allocation->tenant_id)
            ->whereKey($allocation->flash_sale_product_id)->lockForUpdate()->first();
        if (! $enrollment || $quantity < 1
            || ($enrollment->stock_limit !== null && $enrollment->sold_count + $quantity > $enrollment->stock_limit)) {
            throw new \DomainException('Flash sale allocation cannot be counted.');
        }
        $counted = $this->originalLine($allocation, (int) $enrollment->variant_id)->whereNull('flash_sale_counted_at')
            ->update(['flash_sale_counted_at' => now()]);
        if ($counted !== 1 || $enrollment->increment('sold_count', $quantity) !== 1
            || ! $allocation->update(['status' => Status::CAPTURED, 'expires_at' => null])) {
            throw new \DomainException('Flash sale allocation could not be captured.');
        }
    }

    public function campaignFacts(int $tenantId, int $campaignId, ?int $vendorId): array
    {
        $enrollments = DB::table('flash_sale_products as p')->where('p.tenant_id', $tenantId)->where('p.flash_sale_id', $campaignId)
            ->when($vendorId !== null, fn (QueryBuilder $query) => $query->whereExists(fn (QueryBuilder $proposal) => $proposal
                ->selectRaw('1')->from('flash_sale_proposals as v')->whereColumn('v.tenant_id', 'p.tenant_id')
                ->whereColumn('v.approved_enrollment_id', 'p.id')->where('v.vendor_id', $vendorId)));
        $ids = (clone $enrollments)->select('p.id');
        $allocations = DB::table('flash_sale_allocations as a')->where('a.tenant_id', $tenantId)->whereIn('a.flash_sale_product_id', $ids)
            ->when($vendorId !== null, fn (QueryBuilder $query) => $query->whereExists(fn (QueryBuilder $purchase) => $purchase
                ->selectRaw('1')->from('order_items as i')->whereColumn('i.tenant_id', 'a.tenant_id')
                ->whereColumn('i.id', 'a.order_item_id')->whereColumn('i.order_id', 'a.order_id')->where('i.vendor_id', $vendorId)));
        $units = (clone $allocations)->groupBy('a.flash_sale_product_id', 'a.status')
            ->selectRaw('a.flash_sale_product_id, a.status, SUM(a.quantity) AS units')->get()->groupBy('flash_sale_product_id');
        $refunds = (clone $allocations)->join('refund_items as ri', 'ri.order_item_id', '=', 'a.order_item_id')
            ->join('refunds as r', fn ($join) => $join->on('r.id', 'ri.refund_id')->on('r.tenant_id', 'a.tenant_id')->on('r.order_id', 'a.order_id'))
            ->where('r.status', RefundStatus::SUCCEEDED->value)->where('a.status', Status::CAPTURED->value)->groupBy('a.flash_sale_product_id')
            ->selectRaw('a.flash_sale_product_id, SUM(ri.quantity) AS units')->pluck('units', 'flash_sale_product_id');

        return [$enrollments->orderBy('p.id')->get(), $allocations, $units, $refunds];
    }

    public function matchesLine(FlashSaleAllocation $allocation, int $variantId): bool
    {
        return $this->originalLine($allocation, $variantId)->exists();
    }

    private function originalLine(FlashSaleAllocation $allocation, int $variantId): QueryBuilder
    {
        return DB::table('order_items')->where('tenant_id', $allocation->tenant_id)
            ->where('order_id', $allocation->order_id)->where('id', $allocation->order_item_id)
            ->where('flash_sale_product_id', $allocation->flash_sale_product_id)->where('variant_id', $variantId)
            ->where('quantity', $allocation->quantity);
    }
}
