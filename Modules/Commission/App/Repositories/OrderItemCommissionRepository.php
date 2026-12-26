<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Contracts\OrderItemCommissionRepositoryInterface;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Support\RecognizedCommission;
use Modules\Commission\App\Support\SettlementSourceWindow;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use RuntimeException;
use Throwable;

class OrderItemCommissionRepository extends CustomBaseRepository implements OrderItemCommissionRepositoryInterface
{
    public function model(): string
    {
        return OrderItemCommission::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function findByOrderItem(int $tenantId, int $orderItemId): ?OrderItemCommission
    {
        return OrderItemCommission::where('tenant_id', $tenantId)
            ->where('order_item_id', $orderItemId)
            ->first();
    }

    public function lockItemForCapture(OrderItem $item): bool
    {
        return DB::table('order_items')->where('tenant_id', $item->tenant_id)
            ->where('order_id', $item->order_id)->where('id', $item->id)->lockForUpdate()->value('id') !== null;
    }

    public function captureFailure(OrderItem $item): ?object
    {
        return DB::table('commission_capture_failures')->where('tenant_id', $item->tenant_id)
            ->where('order_id', $item->order_id)->where('order_item_id', $item->id)->lockForUpdate()->first();
    }

    public function recordCaptureFailure(OrderItem $item, int $vendorId, ?int $categoryId, ?ResolvedRate $rate, Throwable $error): void
    {
        $now = now();
        DB::table('commission_capture_failures')->upsert([[
            'tenant_id' => $item->tenant_id,
            'order_id' => $item->order_id,
            'order_item_id' => $item->id,
            'vendor_id' => $vendorId,
            'category_id' => $categoryId,
            'resolved_rate' => $rate === null ? null : json_encode($rate->toArray(), JSON_THROW_ON_ERROR),
            'failure_class' => $error::class,
            'failure_reason' => Str::limit($error->getMessage(), 255, ''),
            'last_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['tenant_id', 'order_item_id'], ['resolved_rate', 'failure_class', 'failure_reason', 'last_attempt_at', 'updated_at']);
    }

    public function clearCaptureFailure(OrderItem $item): void
    {
        DB::table('commission_capture_failures')->where('tenant_id', $item->tenant_id)
            ->where('order_id', $item->order_id)->where('order_item_id', $item->id)->delete();
    }

    public function captureFailuresToRetry(): Collection
    {
        // Central maintenance only. All subsequent reads and writes name the owning tenant.
        return DB::table('commission_capture_failures')->orderBy('last_attempt_at')->orderBy('id')->limit(100)->get();
    }

    public function deferCaptureFailure(int $tenantId, int $failureId): void
    {
        DB::table('commission_capture_failures')->where('tenant_id', $tenantId)->where('id', $failureId)->update(['last_attempt_at' => now()]);
    }

    public function unresolvedCaptureCandidates(int $tenantId, int $vendorId, int $currencyId, string $to): LazyCollection
    {
        return DB::table('commission_capture_failures as failure')->join('orders as o', function ($join): void {
            $join->on('o.id', '=', 'failure.order_id')->on('o.tenant_id', '=', 'failure.tenant_id');
        })->join('order_items as oi', function ($join): void {
            $join->on('oi.id', '=', 'failure.order_item_id')->on('oi.order_id', '=', 'failure.order_id')
                ->on('oi.tenant_id', '=', 'failure.tenant_id');
        })->where('failure.tenant_id', $tenantId)->where('failure.vendor_id', $vendorId)->where('o.currency_id', $currencyId)
            ->where(fn ($owner) => $owner->where('o.vendor_id', $vendorId)
                ->orWhere(fn ($legacy) => $legacy->whereNull('o.vendor_id')->whereRaw('COALESCE(o.pricing_snapshot_version, 1) < 2')))
            ->where(fn ($owner) => $owner->where('oi.vendor_id', $vendorId)
                ->orWhere(fn ($legacy) => $legacy->whereNull('oi.vendor_id')->whereRaw('COALESCE(o.pricing_snapshot_version, 1) < 2')))
            ->where('failure.created_at', '<', $to)
            ->select('failure.id as failure_id', 'failure.order_id', 'failure.order_item_id', 'failure.created_at as failed_at')
            ->lazyById(200, 'failure.id', 'failure_id');
    }

    public function hasRepairedCapture(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): bool
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)->where('currency_id', $currencyId)
            ->where('order_id', $orderId)->where('order_item_id', $orderItemId)
            ->whereNotExists(fn ($failures) => $failures->selectRaw('1')->from('commission_capture_failures')
                ->where('tenant_id', $tenantId)->where('order_item_id', $orderItemId))->exists();
    }

    public function subsidyReviewPage(int $afterId, int $limit): array
    {
        // Central discovery reads only opaque source identities, from previously retained funding proof.
        return OrderItemCommission::query()->where('id', '>', $afterId)
            ->whereIn('status', [CommissionStatus::PENDING->value, CommissionStatus::REVERSED->value])
            ->whereNotNull('funding_occurred_at')->whereNotNull('funding_recorded_at')
            ->whereNull('available_at')->whereNull('settled_at')->where('gross_amount', '0.00')
            ->where('base_components->coupon_funding_review_required', true)
            ->orderBy('id')->limit($limit)
            ->get(['tenant_id', 'vendor_id', 'currency_id', 'id', 'order_id', 'order_item_id'])
            ->map(static fn (OrderItemCommission $row): array => [
                'tenant_id' => (int) $row->tenant_id, 'vendor_id' => (int) $row->vendor_id, 'currency_id' => (int) $row->currency_id,
                'source_id' => (int) $row->id, 'order_id' => (int) $row->order_id, 'order_item_id' => (int) $row->order_item_id,
            ])->all();
    }

    public function hasClearedSubsidyReview(int $tenantId, int $vendorId, int $currencyId, int $sourceId): bool
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)->where('currency_id', $currencyId)->whereKey($sourceId)
            ->whereNotNull('available_at')->whereNotNull('funding_occurred_at')->whereNotNull('funding_recorded_at')
            ->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::SETTLED->value, CommissionStatus::REVERSED->value])->exists();
    }

    /**
     * Vendor-scoped reads — the row already carries the snapshotted vendor_id,
     * so no product hop is needed at read time (research.md R4).
     */
    private function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        return OrderItemCommission::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId);
    }

    public function lockForReversal(int $tenantId, int $commissionId): ?OrderItemCommission
    {
        return OrderItemCommission::where('tenant_id', $tenantId)->whereKey($commissionId)->lockForUpdate()->first();
    }

    /**
     * Find commissions within a settlement window.
     */
    private function forSettlement(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Builder
    {
        [$from, $to] = SettlementSourceWindow::normalize($from, $to);

        $query = OrderItemCommission::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId);
        if (! Schema::hasColumn('order_item_commissions', 'available_at')) {
            return $query->where('created_at', '>=', $from)->where('created_at', '<', $to);
        }

        return $query->where(fn (Builder $effective) => $effective
            ->where(fn (Builder $available) => $available->where('available_at', '>=', $from)->where('available_at', '<', $to))
            ->orWhere(fn (Builder $legacy) => $legacy->whereNull('available_at')->where('created_at', '>=', $from)->where('created_at', '<', $to)));
    }

    public function findScopedOrder(int $orderId, ?int $tenantId): ?Order
    {
        return Order::query()->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))->find($orderId);
    }

    public function itemForCapture(int $itemId, ?int $tenantId, ?int $orderId = null): ?OrderItem
    {
        return OrderItem::query()->with(['order', 'product'])
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->when($orderId !== null, fn ($query) => $query->where('order_id', $orderId))
            ->find($itemId);
    }

    public function loadCaptureItems(Order $order): void
    {
        $order->loadMissing('items.product');
    }

    public function confirmedAt(Order $order): ?DateTimeInterface
    {
        return $order->statusHistory()->where('tenant_id', $order->tenant_id)
            ->where('to_status', OrderStatus::CONFIRMED->value)->oldest('id')->value('created_at');
    }

    public function wasConfirmed(Order $order): bool
    {
        return $order->statusHistory()->where('tenant_id', $order->tenant_id)
            ->where('to_status', OrderStatus::CONFIRMED->value)->exists();
    }

    public function lockCaptured(int $tenantId, int $itemId): ?OrderItemCommission
    {
        return OrderItemCommission::where('tenant_id', $tenantId)->where('order_item_id', $itemId)
            ->lockForUpdate()->first();
    }

    public function persist(OrderItemCommission $commission): void
    {
        if (! $commission->save()) {
            throw new RuntimeException('Commission capture persistence was cancelled.');
        }
    }

    public function primaryCategoryId(int $productId): ?int
    {
        $categoryId = DB::table('product_category')->where('product_id', $productId)
            ->orderByDesc('is_primary')->orderBy('category_id')->value('category_id');

        return $categoryId === null ? null : (int) $categoryId;
    }

    public function markReversedIfUnsettled(OrderItemCommission $commission): void
    {
        OrderItemCommission::where('tenant_id', $commission->tenant_id)->whereKey($commission->id)
            ->whereNull('settled_at')->where('status', '!=', CommissionStatus::SETTLED->value)
            ->update(['status' => CommissionStatus::REVERSED->value]);
    }

    public function markSettled(int $tenantId, int $vendorId, int $currencyId, array $commissionIds): int
    {
        return RecognizedCommission::query($this->whereOwnedByVendor($vendorId, $tenantId))
            ->where('currency_id', $currencyId)->whereIntegerInRaw('id', $commissionIds)
            ->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::REVERSED->value])->whereNull('settled_at')
            ->update(['status' => CommissionStatus::SETTLED->value, 'settled_at' => now()]);
    }

    public function statementFees(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable
    {
        return RecognizedCommission::query($this->forSettlement($tenantId, $vendorId, $currencyId, $from, $to))
            ->orderByRaw('COALESCE(available_at, created_at)')->orderBy('id')->lazy(500);
    }

    public function recognizedFees(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, bool $unsettledOnly = false): Collection
    {
        $fees = RecognizedCommission::query($this->forSettlement($tenantId, $vendorId, $currencyId, $from, $to));
        if ($unsettledOnly) {
            $fees->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::REVERSED->value])->whereNull('settled_at');
        }

        return $fees->get();
    }

    public function feesForItems(int $tenantId, int $vendorId, int $currencyId, array $itemIds): Collection
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            ->where('currency_id', $currencyId)->whereIntegerInRaw('order_item_id', $itemIds)->get();
    }

    public function recognizedItemIds(int $tenantId, int $vendorId, int $currencyId): QueryBuilder
    {
        return RecognizedCommission::query($this->whereOwnedByVendor($vendorId, $tenantId)
            ->where('currency_id', $currencyId))->select('order_item_id')->toBase();
    }
}
