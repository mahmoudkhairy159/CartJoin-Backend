<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\OrderReturn\App\Contracts\ReturnItemRepositoryInterface;
use Modules\OrderReturn\App\Models\ReturnItem;

class ReturnItemRepository extends CustomBaseRepository implements ReturnItemRepositoryInterface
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

    /** @return Collection<int, ReturnItem> */
    public function ownedByVendor(int $returnRequestId, int $orderId, int $vendorId, int $tenantId): Collection
    {
        return ReturnItem::where('return_request_id', $returnRequestId)
            ->whereIn('order_item_id', self::frozenOrderLines($orderId, $vendorId, $tenantId))
            ->get();
    }

    public static function frozenOrderLines(int $orderId, int $vendorId, int $tenantId): Builder
    {
        return DB::table('order_items')->select('id')
            ->where('order_id', $orderId)->where('tenant_id', $tenantId)->where('vendor_id', $vendorId);
    }
}
