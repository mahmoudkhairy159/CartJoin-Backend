<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\OrderReturn\App\Models\ReturnItem;

class ReturnItemRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ReturnItem::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): ReturnItem
    {
        return parent::createOne($data);
    }

    /**
     * BaseRepository::updateOne() returns a bool (false when the write
     * failed), not the model — returning it straight through from a method
     * typed `: ReturnItem` raised
     * "Return value must be of type ReturnItem, false returned" and turned
     * every update into a 500. The row is re-read and returned; a failed
     * write raises instead of silently reporting success.
     */
    public function update(array $data, $id): ReturnItem
    {
        if (parent::updateOne($data, (int) $id) === false) {
            throw new \RuntimeException('Failed to update ReturnItem ['.$id.'].');
        }

        return ReturnItem::findOrFail((int) $id);
    }

    /**
     * The lines of a return that belong to one vendor, within one tenant —
     * the same product_id → vendor_id hop the request-level scope uses.
     *
     * @return Collection<int, ReturnItem>
     */
    public function ownedByVendor(int $returnRequestId, int $vendorId, int $tenantId): Collection
    {
        return ReturnItem::where('return_request_id', $returnRequestId)
            ->whereIn('order_item_id', function ($sub) use ($vendorId, $tenantId): void {
                $sub->select('order_items.id')
                    ->from('order_items')
                    ->join('products', 'products.id', '=', 'order_items.product_id')
                    ->where('products.vendor_id', $vendorId)
                    ->where('order_items.tenant_id', $tenantId);
            })
            ->get();
    }
}
