<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderItemRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;

class OrderItemRepository extends CustomBaseRepository implements OrderItemRepositoryInterface
{
    public function model(): string
    {
        return OrderItem::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function forStock(Order $order): Collection
    {
        return $order->items()->where('tenant_id', $order->tenant_id)->orderBy('variant_id')->get();
    }

    public function forAmendment(Order $order): Collection
    {
        return $order->items()->where('tenant_id', $order->tenant_id)->orderBy('id')
            ->get(['id', 'variant_id', 'quantity', 'refunded_qty']);
    }

    public function requireLine(Order $order, int $id): void
    {
        $order->items()->where('tenant_id', $order->tenant_id)->whereKey($id)->firstOrFail();
    }

    public function lockForReplacement(Order $order, array $ids): Collection
    {
        return $order->items()->where('tenant_id', $order->tenant_id)->whereIn('id', $ids)
            ->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Scope order items to those owned by a specific vendor within a tenant.
     * Derives ownership through `order_items.product_id → products.vendor_id`
     * (module doc §4), NOT through `variant.product`: `variant_id` is a
     * nullable soft ref, so a variant-based hop silently drops items whose
     * variant row was deleted even though the vendor still owns them.
     * Mirrors the pattern established in Shipping/Inventory.
     */
    public function whereOwnedByVendor(Builder $query, int $vendorId, int $tenantId): Builder
    {
        return $query->whereHas('product', function (Builder $q) use ($vendorId, $tenantId): void {
            $q->where('vendor_id', $vendorId)
                ->where('tenant_id', $tenantId);
        });
    }
}
