<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\OrderItem;

class OrderItemRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return OrderItem::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Scope order items to those owned by a specific vendor within a tenant.
     * Joins through order_items -> product_variants -> products -> vendor_id.
     * Mirrors the pattern established in Shipping/Inventory.
     */
    public function whereOwnedByVendor(Builder $query, int $vendorId, int $tenantId): Builder
    {
        return $query->whereHas('variant.product', function (Builder $q) use ($vendorId, $tenantId): void {
            $q->where('vendor_id', $vendorId)
                ->where('tenant_id', $tenantId);
        });
    }
}
